<?php
namespace TotalSEO\Modules\Tools;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Small site tools: hide the WordPress version, close XML-RPC, maintenance
 * mode, tracking IDs (GA4, Tag Manager, Facebook Pixel, verification tags) and
 * HTML/JS/CSS snippets. Every feature is off until switched on, and a feature
 * that is off registers no hook at all, so it costs nothing.
 */
final class Tools {

	public const SNIPPETS = 'tseo_snippets';

	public function register(): void {
		$s = Settings::all();
		Headers::register();

		if ( ! empty( $s['tools_xmlrpc_off'] ) ) {
			if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
				status_header( 403 ); // Stop before WordPress does any work for the request.
				exit;
			}
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter( 'wp_headers', array( $this, 'drop_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( ! empty( $s['tools_hide_version'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_filter( 'script_loader_src', array( $this, 'strip_wp_ver' ), 15 );
			add_filter( 'style_loader_src', array( $this, 'strip_wp_ver' ), 15 );
		}
		if ( '' !== (string) $s['tools_revisions'] ) {
			$keep = max( 0, (int) $s['tools_revisions'] );
			add_filter( 'wp_revisions_to_keep', static fn() => $keep, 99 );
		}
		if ( ! empty( $s['tools_pings_off'] ) || ! empty( $s['tools_comments_off'] ) ) {
			add_filter( 'pings_open', '__return_false', 99 );
			add_filter( 'pre_option_default_ping_status', static fn() => 'closed' );
		}
		if ( ! empty( $s['tools_comments_off'] ) ) {
			$this->disable_comments( ! empty( $s['tools_comments_hide'] ) );
		}
		if ( ! empty( $s['tools_rest_users'] ) ) {
			add_filter( 'rest_endpoints', array( $this, 'hide_rest_users' ) );
		}
		if ( ! empty( $s['tools_login_errors'] ) ) {
			add_filter( 'login_errors', fn() => __( 'The user name or password is not correct.', 'total-seo' ) );
		}
		if ( ! empty( $s['tools_maint'] ) ) {
			add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 100 );
		}
		if ( is_admin() ) {
			return;
		}
		if ( ! empty( $s['tools_author_enum'] ) ) {
			add_action( 'parse_request', array( $this, 'block_author_enum' ) );
		}
		if ( ! empty( $s['tools_maint'] ) ) {
			add_action( 'template_redirect', array( $this, 'maintenance' ), 0 );
		}
		if ( '' !== self::valid_ids()['adsense'] ) {
			add_action( 'parse_request', array( $this, 'ads_txt' ) );
		}
		if ( '' !== trim( $s['track_gsc'] . $s['track_bing'] ) ) {
			add_action( 'wp_head', array( $this, 'verification' ), 1 );
		}
		if ( class_exists( 'WooCommerce' ) && ! empty( $s['track_woo_events'] ) && '' !== $this->tracking_js() ) {
			WooEvents::register_cart_hooks();
			add_action( 'wp_footer', array( $this, 'woo_events' ), 25 );
		}
		if ( '' !== $this->tracking_js() ) {
			add_action( 'wp_footer', array( $this, 'tracking' ), 98 );
		}
		$snips = get_option( self::SNIPPETS, array() );
		if ( is_array( $snips ) && $snips ) {
			add_action( 'wp_head', fn() => $this->snippets( 'head' ), 99 );
			add_action( 'wp_body_open', fn() => $this->snippets( 'body' ) );
			add_action( 'wp_footer', fn() => $this->snippets( 'footer' ), 99 );
		}
	}

	/* ------------------------------------------------------------ Comments */

	private function disable_comments( bool $hide_existing ): void {
		add_filter( 'comments_open', '__return_false', 99 );
		add_filter( 'pre_option_default_comment_status', static fn() => 'closed' );
		if ( $hide_existing ) {
			add_filter( 'comments_array', '__return_empty_array', 99 );
			add_filter( 'get_comments_number', '__return_zero', 99 );
		}
		add_action(
			'init',
			static function () {
				foreach ( get_post_types() as $type ) {
					if ( post_type_supports( $type, 'comments' ) ) {
						remove_post_type_support( $type, 'comments' );
						remove_post_type_support( $type, 'trackbacks' );
					}
				}
			},
			100
		);
		add_filter(
			'rest_endpoints',
			static function ( $e ) {
				foreach ( array_keys( $e ) as $route ) {
					if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
						unset( $e[ $route ] );
					}
				}
				return $e;
			}
		);
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_action( 'admin_menu', static fn() => remove_menu_page( 'edit-comments.php' ), 999 );
		add_action(
			'admin_init',
			static function () {
				global $pagenow;
				if ( 'edit-comments.php' === $pagenow || 'options-discussion.php' === $pagenow ) {
					wp_safe_redirect( admin_url() );
					exit;
				}
			}
		);
		add_action( 'admin_bar_menu', static fn( $bar ) => $bar->remove_node( 'comments' ), 999 );
	}

	/* ------------------------------------------------------------ Security */

	public function drop_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/** Removes ?ver= only when it equals the WordPress version; plugin and theme versions stay. */
	public function strip_wp_ver( $src ) {
		global $wp_version;
		return is_string( $src ) && false !== strpos( $src, 'ver=' . $wp_version ) ? remove_query_arg( 'ver', $src ) : $src;
	}

	/** Visitors cannot list users through the REST API; logged-in users keep it. */
	public function hide_rest_users( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}

	/** /?author=1 would otherwise redirect to /author/username/ and reveal the login name. */
	public function block_author_enum( $wp ): void {
		if ( ! is_user_logged_in() && isset( $_GET['author'] ) && ! is_array( $_GET['author'] ) && preg_match( '/^\d+$/', (string) wp_unslash( $_GET['author'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/* ------------------------------------------------------------ Maintenance */

	public function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'tseo-maint',
				'title' => '<span style="background:#d63638;color:#fff;padding:2px 8px;border-radius:3px">' . esc_html__( 'Maintenance mode ON', 'total-seo' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=total-seo&tab=tools' ),
			)
		);
	}

	private static function client_ip(): string {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	public static function maintenance_bypass(): bool {
		if ( current_user_can( 'manage_options' ) || apply_filters( 'tseo_maintenance_bypass', false ) ) {
			return true;
		}
		$ips = preg_split( '/[\s,]+/', (string) Settings::get( 'tools_maint_ips' ), -1, PREG_SPLIT_NO_EMPTY );
		return in_array( self::client_ip(), (array) $ips, true );
	}

	public function maintenance(): void {
		if ( self::maintenance_bypass() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST && is_user_logged_in() ) ) {
			return;
		}
		$title = (string) Settings::get( 'tools_maint_title' );
		$msg   = (string) Settings::get( 'tools_maint_msg' );
		$title = '' !== $title ? $title : __( 'Back soon', 'total-seo' );
		$msg   = '' !== $msg ? $msg : __( 'We are doing some maintenance. Please come back in a few minutes.', 'total-seo' );
		$code = '200' === (string) Settings::get( 'tools_maint_mode' ) ? 200 : 503;
		status_header( $code );
		if ( 503 === $code ) {
			header( 'Retry-After: 3600' );
		}
		header( 'Cache-Control: no-store, max-age=0' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font:18px/1.6 system-ui,sans-serif;background:#f6f7f7;color:#1d2327;text-align:center}main{max-width:560px;padding:24px}h1{font-size:2rem;margin:0 0 .5rem}</style></head><body><main><h1>' . esc_html( $title ) . '</h1><p>' . wp_kses_post( nl2br( $msg ) ) . '</p></main></body></html>';
		exit;
	}

	/* ------------------------------------------------------------ Tracking */

	private function wants_tracking(): bool {
		if ( \TotalSEO\Support\Builders::editing() ) {
			return false;
		}
		if ( Settings::get( 'track_skip_editors' ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return false;
		}
		return (bool) apply_filters( 'tseo_tracking_allowed', true );
	}

	/** Serve /ads.txt for AdSense when no physical file exists (the web server would answer first). */
	public function ads_txt(): void {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '/ads.txt' !== untrailingslashit( $path ) ) {
			return;
		}
		$pub = str_replace( 'ca-pub-', 'pub-', self::valid_ids()['adsense'] );
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo 'google.com, ' . esc_html( $pub ) . ", DIRECT, f08c47fec0942fa0\n";
		exit;
	}

	public function verification(): void {
		foreach ( array( 'track_gsc' => 'google-site-verification', 'track_bing' => 'msvalidate.01' ) as $k => $name ) {
			$v = trim( (string) Settings::get( $k ) );
			if ( '' !== $v ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $v ) . '" />' . "\n";
			}
		}
	}

	public static function valid_ids(): array {
		$gtm = strtoupper( trim( (string) Settings::get( 'track_gtm' ) ) );
		$ga  = strtoupper( trim( (string) Settings::get( 'track_ga4' ) ) );
		$fb  = trim( (string) Settings::get( 'track_fb' ) );
		$ads = strtoupper( trim( (string) Settings::get( 'track_ads' ) ) );
		$ap  = strtolower( trim( (string) Settings::get( 'track_adsense' ) ) );
		return array(
			'ads' => preg_match( '/^AW-\d{6,14}$/', $ads ) ? $ads : '',
			'adsense' => preg_match( '/^ca-pub-\d{10,20}$/', $ap ) ? $ap : '',
			'gtm' => preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ? $gtm : '',
			'ga'  => preg_match( '/^G-[A-Z0-9]{6,14}$/', $ga ) ? $ga : '',
			'fb'  => preg_match( '/^\d{6,20}$/', $fb ) ? $fb : '',
		);
	}

	/** One tiny loader for everything: no library, nothing on the page unless an ID is set. */
	private function tracking_js(): string {
		$ids = self::valid_ids();
		if ( ! array_filter( $ids ) ) {
			return '';
		}
		$cfg = array(
			'gtm'     => $ids['gtm'],
			'ga'     => $ids['ga'],
			'fb'     => $ids['fb'],
			'ads'    => $ids['ads'],
			'adsense' => $ids['adsense'],
			'wait'   => (bool) Settings::get( 'track_delay' ),
			'cookie' => trim( (string) Settings::get( 'track_consent_cookie' ) ),
			'cm'     => Settings::module_enabled( 'consent' ),
		);
		return '(function(c){var w=window,d=document,done={},started=!c.wait,A=0,l=function(u){var s=d.createElement("script");s.async=1;s.src=u;d.head.appendChild(s)};var Q=[];function send(e,k){if(!e.d)e.d={};if(e.d[k]||!done[k])return;var x=e[k];if(!x)return;e.d[k]=1;if(k=="fb"&&w.fbq)fbq("track",x[0],x[1]);else if((k=="ga"||k=="ads")&&w.gtag)gtag("event",x[0],x[1])}function flush(k){Q.forEach(function(e){send(e,k)})}w.tseoEvent=function(e){Q.push(e);["fb","ga","ads"].forEach(function(k){send(e,k)});if(c.gtm&&e.dl){w.dataLayer=w.dataLayer||[];w.dataLayer.push(e.dl)}};function load(k){if(done[k])return;done[k]=1;w.dataLayer=w.dataLayer||[];if(k=="gtm"&&c.gtm){w.dataLayer.push({"gtm.start":Date.now(),event:"gtm.js"});l("https://www.googletagmanager.com/gtm.js?id="+c.gtm)}if((k=="ga"&&c.ga)||(k=="ads"&&c.ads)){if(!w.gtag){w.gtag=function(){w.dataLayer.push(arguments)};gtag("js",new Date());l("https://www.googletagmanager.com/gtag/js?id="+(k=="ga"?c.ga:c.ads))}gtag("config",k=="ga"?c.ga:c.ads)}if(k=="adsense"&&c.adsense){l("https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client="+c.adsense)}if(k=="fb"&&c.fb&&!w.fbq){var n=w.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];l("https://connect.facebook.net/en_US/fbevents.js");fbq("init",c.fb);fbq("track","PageView")}flush(k)}function run(a){if(!a||a.statistics||a.marketing)load("gtm");if(!a||a.statistics)load("ga");if(!a||a.marketing)load("ads");if(!a||a.marketing)load("adsense");if(!a||a.marketing)load("fb")}function ok(){return!c.cookie||d.cookie.split(";").some(function(x){return x.trim().indexOf(c.cookie+"=")===0})}function fire(){if(!started)return;if(c.cm){if(A)run(A)}else if(ok())run(0)}if(c.cm)d.addEventListener("tseo:consent",function(e){A=e.detail.allowed;fire()});if(c.wait){var ev=["mousemove","keydown","touchstart","scroll","click"],f=function(){if(started)return;started=1;ev.forEach(function(e){removeEventListener(e,f)});fire()};ev.forEach(function(e){addEventListener(e,f,{passive:true})})}else fire()})(' . wp_json_encode( $cfg ) . ');';
	}

	/** Shop events (view product, cart, checkout, purchase). Printed only on shop pages and only when a tag is configured. */
	public function woo_events(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! Settings::get( 'track_woo_events' ) || ! $this->wants_tracking() || ! array_filter( self::valid_ids() ) ) {
			return;
		}
		echo '<script>' . WooEvents::script() . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_json_encode() of plain values.
	}

	public function tracking(): void {
		if ( $this->wants_tracking() ) {
			echo '<script>' . $this->tracking_js() . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- built from validated IDs and wp_json_encode().
		}
	}

	/* ------------------------------------------------------------ Snippets */

	private function in_scope( string $scope ): bool {
		if ( '' === $scope || 'all' === $scope ) {
			return true;
		}
		if ( 'home' === $scope ) {
			return is_front_page() || is_home();
		}
		if ( 0 === strpos( $scope, 'type:' ) ) {
			return is_singular( substr( $scope, 5 ) );
		}
		if ( 0 === strpos( $scope, 'url:' ) ) {
			$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return (bool) preg_match( '#^' . str_replace( '\*', '.*', preg_quote( substr( $scope, 4 ), '#' ) ) . '$#', $path );
		}
		return false;
	}

	private function snippets( string $location ): void {
		static $list = null;
		if ( null === $list ) {
			$list = get_option( self::SNIPPETS, array() );
			$list = is_array( $list ) ? $list : array();
		}
		foreach ( $list as $sn ) {
			if ( empty( $sn['active'] ) || ( $sn['location'] ?? '' ) !== $location || ! $this->in_scope( (string) ( $sn['scope'] ?? 'all' ) ) ) {
				continue;
			}
			if ( 'visitors' === ( $sn['audience'] ?? 'all' ) && is_user_logged_in() ) {
				continue;
			}
			echo "\n" . (string) $sn['code'] . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- raw code by design; only users with unfiltered_html can save it.
		}
	}
}
