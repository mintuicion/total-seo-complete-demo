<?php
namespace TotalSEO\Modules\Consent;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie consent: banner, blocking of scripts and frames until consent, cookie catalogue, deletion of
 * cookies that were not accepted, Google Consent Mode v2 and a log that proves each choice.
 * The banner itself is drawn in the browser from one configuration, so cached pages stay valid for everyone.
 */
final class Consent {

	public const CATALOGUE = 'tseo_cookies';
	public const COOKIE    = 'tseo_consent';
	public const SCAN      = 'tseo_scan_token';

	/** Models: opt-in (EU, UK, Latin America) or opt-out (US). */
	public const REGIONS = array( 'eu' => 'optin', 'uk' => 'optin', 'latam' => 'optin', 'us' => 'optout' );

	private const GOOGLE = array( 'google-analytics.com', 'analytics.google.com', 'googletagmanager.com', 'doubleclick.net', 'googleadservices.com', 'googlesyndication.com' );

	public function register(): void {
		if ( wp_doing_ajax() ) {
			add_action( 'wp_ajax_nopriv_tseo_consent_log', array( __CLASS__, 'ajax_log' ) );
			add_action( 'wp_ajax_tseo_consent_log', array( __CLASS__, 'ajax_log' ) );
			add_action( 'wp_ajax_nopriv_tseo_consent_geo', array( __CLASS__, 'ajax_geo' ) );
			add_action( 'wp_ajax_tseo_consent_geo', array( __CLASS__, 'ajax_geo' ) );
			return;
		}
		add_shortcode( 'tseo_cookie_settings', array( __CLASS__, 'shortcode_settings' ) );
		add_shortcode( 'tseo_cookie_policy', array( __CLASS__, 'shortcode_policy' ) );
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_head', array( $this, 'consent_mode' ), 1 );
		add_action( 'wp_footer', array( $this, 'footer' ), 20 );
		add_action( 'template_redirect', array( $this, 'start' ), 3 );
	}

	/* ------------------------------------------------------------ Scan mode */

	/** True on the pages the admin cookie scanner loads: nothing is blocked so every service sets its cookies. */
	public static function scanning(): bool {
		if ( empty( $_GET['tseo_scan'] ) || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return false;
		}
		$token = (string) get_transient( self::SCAN );
		return '' !== $token && hash_equals( $token, sanitize_text_field( wp_unslash( $_GET['tseo_scan'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/* ------------------------------------------------------------ Texts and configuration */

	public static function categories(): array {
		return Known::category_labels();
	}

	public static function strings(): array {
		$s = Settings::all();
		$o = static fn( string $k, string $d ): string => '' !== trim( (string) $s[ $k ] ) ? (string) $s[ $k ] : $d;
		return array(
			'title'     => $o( 'consent_title', __( 'We value your privacy', 'total-seo' ) ),
			'msg_optin' => $o( 'consent_msg', __( 'We use cookies to make this site work and, only if you agree, to measure how it is used and to show relevant content and ads. You can accept all, reject all or choose what you allow.', 'total-seo' ) ),
			'msg_optout' => $o( 'consent_msg_us', __( 'We use cookies and similar technologies. You can opt out of the sale or sharing of your personal information and of non-essential cookies at any time.', 'total-seo' ) ),
			'accept'    => $o( 'consent_lbl_accept', __( 'Accept all', 'total-seo' ) ),
			'reject'    => $o( 'consent_lbl_reject', __( 'Reject all', 'total-seo' ) ),
			'custom'    => $o( 'consent_lbl_custom', __( 'Customize', 'total-seo' ) ),
			'save'      => $o( 'consent_lbl_save', __( 'Save my choices', 'total-seo' ) ),
			'optout'    => $o( 'consent_lbl_optout', __( 'Do not sell or share my personal information', 'total-seo' ) ),
			'tab'       => __( 'Cookie settings', 'total-seo' ),
			'policy'    => __( 'Privacy policy', 'total-seo' ),
			'cpolicy'   => __( 'Cookie policy', 'total-seo' ),
			'always'    => __( 'Always active', 'total-seo' ),
			'details'   => __( 'Show cookies', 'total-seo' ),
			'none'      => __( 'No cookies in this category.', 'total-seo' ),
			'name'      => __( 'Name', 'total-seo' ),
			'provider'  => __( 'Provider', 'total-seo' ),
			'purpose'   => __( 'Purpose', 'total-seo' ),
			'duration'  => __( 'Duration', 'total-seo' ),
			'close'     => __( 'Close', 'total-seo' ),
			'gpc'       => __( 'Your browser sends a Global Privacy Control signal, so marketing cookies are off.', 'total-seo' ),
			'blocked'   => __( 'This content needs cookies you have not accepted.', 'total-seo' ),
		);
	}

	/** Catalogue entries: name (may end in *) => category, provider, duration, purpose, delete flag. */
	public static function catalogue(): array {
		$c = get_option( self::CATALOGUE, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function config(): array {
		$s    = Settings::all();
		$regs = array_values( array_intersect( (array) $s['consent_regions'], array_keys( self::REGIONS ) ) );
		$regs = $regs ? $regs : array( 'eu' );
		$cats = array();
		foreach ( self::categories() as $id => $l ) {
			$cats[ $id ] = array( 'id' => $id, 'name' => $l[0], 'desc' => $l[1], 'cookies' => array() );
		}
		$del   = array();
		$guard = array();
		foreach ( self::catalogue() as $name => $e ) {
			$cat = isset( $cats[ $e['c'] ?? '' ] ) ? $e['c'] : '';
			if ( '' !== $cat ) {
				$cats[ $cat ]['cookies'][] = array( 'n' => (string) $name, 'p' => (string) ( $e['p'] ?? '' ), 'u' => (string) ( $e['u'] ?? '' ), 'd' => (string) ( $e['d'] ?? '' ) );
			}
			if ( '' !== $cat && 'necessary' !== $cat ) {
				$guard[] = array( (string) $name, $cat );
			}
			if ( ! empty( $e['x'] ) && 'necessary' !== $cat ) {
				$del[] = array( (string) $name, '' !== $cat ? $cat : 'marketing' );
			}
		}
		$policy = '' !== trim( (string) $s['consent_policy_url'] ) ? (string) $s['consent_policy_url'] : (string) get_privacy_policy_url();
		return array(
			'v'        => (int) $s['consent_version'],
			'days'     => max( 1, (int) $s['consent_days'] ),
			'reask'    => max( 0, (int) $s['consent_reask_days'] ),
			'pos'      => in_array( $s['consent_position'], array( 'center', 'bar', 'left', 'right' ), true ) ? $s['consent_position'] : 'bar',
			'regions'  => $regs,
			'models'   => array_map( static fn( $r ) => ! empty( $s['consent_strict'] ) ? 'optin' : self::REGIONS[ $r ], $regs ),
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'log'      => ! empty( $s['consent_log'] ),
			'gcm'      => in_array( $s['consent_gcm'], array( 'off', 'basic', 'advanced' ), true ) ? $s['consent_gcm'] : 'basic',
			'tab'      => ! empty( $s['consent_tab'] ),
			'backdrop' => ! empty( $s['consent_backdrop'] ),
			'colors'   => array( 'p' => self::color( $s['consent_color'], '#1d4ed8' ), 'bg' => self::color( $s['consent_bg'], '#ffffff' ), 'tx' => self::color( $s['consent_text'], '#1f2937' ) ),
			'policy'   => $policy,
			'cpolicy'  => (string) $s['consent_cookie_policy_url'],
			'txt'      => self::strings(),
			'cats'     => array_values( $cats ),
			'del'      => $del,
			'guard'    => $guard,
		);
	}

	private static function color( $v, string $d ): string {
		return is_string( $v ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $v ) ? $v : $d;
	}

	/* ------------------------------------------------------------ Front end */

	/** Google Consent Mode v2: everything denied until the visitor decides. */
	public function consent_mode(): void {
		if ( self::scanning() ) {
			return;
		}
		$gcm = (string) Settings::get( 'consent_gcm' );
		if ( 'off' === $gcm ) {
			return;
		}
		$v = (int) Settings::get( 'consent_version' );
		echo '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}(function(){var m=document.cookie.match(/(?:^|; )' . self::COOKIE . '=(\d+)\.\d+\.([pnsm0]*)/),c=m&&+m[1]===' . (int) $v . '?m[2]:"",g=function(x){return c.indexOf(x)>-1?"granted":"denied"};gtag("consent","default",{ad_storage:g("m"),ad_user_data:g("m"),ad_personalization:g("m"),analytics_storage:g("s"),functionality_storage:g("p"),personalization_storage:g("p"),security_storage:"granted",wait_for_update:500});gtag("set","ads_data_redaction",true)})();</script>' . "\n";
	}

	public function footer(): void {
		if ( self::scanning() || is_feed() || is_embed() || \TotalSEO\Support\Builders::editing() ) {
			return;
		}
		$json = wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		echo '<script type="application/json" id="tseo-consent-cfg">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<script src="' . esc_url( TSEO_COOKIES_URL . 'assets/js/consent.js?ver=' . TSEO_COOKIES_VERSION ) . '" defer></script>' . "\n";
	}

	public static function shortcode_settings( $atts = array() ): string {
		$a = shortcode_atts( array( 'text' => '' ), (array) $atts );
		return '<a href="#cookie-settings" class="tseo-cookie-link" data-tseo-consent-open>' . esc_html( '' !== $a['text'] ? $a['text'] : __( 'Cookie settings', 'total-seo' ) ) . '</a>';
	}

	/** Cookie policy table, rendered on the server so it is part of the cached page. */
	public static function shortcode_policy(): string {
		$cat   = self::catalogue();
		$out   = '';
		$groups = array();
		foreach ( $cat as $name => $e ) {
			$groups[ $e['c'] ?? 'unclassified' ][ $name ] = $e;
		}
		foreach ( self::categories() as $id => $l ) {
			$out .= '<h3>' . esc_html( $l[0] ) . '</h3><p>' . esc_html( $l[1] ) . '</p>';
			$out .= self::policy_table( $groups[ $id ] ?? array() );
		}
		if ( ! empty( $groups['unclassified'] ) ) {
			$out .= '<h3>' . esc_html__( 'Not classified yet', 'total-seo' ) . '</h3>' . self::policy_table( $groups['unclassified'] );
		}
		return '<div class="tseo-cookie-policy">' . $out . '<p>' . self::shortcode_settings() . '</p></div>';
	}

	private static function policy_table( array $rows ): string {
		if ( ! $rows ) {
			return '<p><em>' . esc_html__( 'No cookies in this category.', 'total-seo' ) . '</em></p>';
		}
		$h = '<div style="overflow-x:auto"><table><thead><tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><th>' . esc_html__( 'Provider', 'total-seo' ) . '</th><th>' . esc_html__( 'Purpose', 'total-seo' ) . '</th><th>' . esc_html__( 'Duration', 'total-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $name => $e ) {
			$h .= '<tr><td><code>' . esc_html( (string) $name ) . '</code></td><td>' . esc_html( (string) ( $e['p'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $e['u'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $e['d'] ?? '' ) ) . '</td></tr>';
		}
		return $h . '</tbody></table></div>';
	}

	/* ------------------------------------------------------------ Blocking */

	public function start(): void {
		if ( self::scanning() || is_feed() || is_embed() || \TotalSEO\Support\Builders::editing() || is_preview() || empty( Settings::get( 'consent_block' ) ) ) {
			return;
		}
		ob_start( array( $this, 'block' ) );
	}

	/** @return array<int,array{0:string,1:string}> fragment, category */
	private static function rules( bool $advanced ): array {
		$rules = array();
		foreach ( Known::services() as $svc ) {
			if ( $advanced && self::is_google( $svc[0] ) ) {
				continue;
			}
			$rules[] = array( $svc[0], $svc[2] );
			foreach ( $svc[3] as $kw ) {
				$rules[] = array( $kw, $svc[2] );
			}
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) Settings::get( 'consent_rules' ) ) as $line ) {
			if ( preg_match( '/^\s*(\S+)\s+(preferences|statistics|marketing)\s*$/i', $line, $m ) ) {
				$rules[] = array( $m[1], strtolower( $m[2] ) );
			}
		}
		return $rules;
	}

	private static function is_google( string $fragment ): bool {
		foreach ( self::GOOGLE as $g ) {
			if ( false !== strpos( $fragment, $g ) ) {
				return true;
			}
		}
		return false;
	}

	/** Category of a script or frame, or '' if it needs no consent. */
	public static function category_of( string $haystack, array $rules ): string {
		foreach ( $rules as $r ) {
			if ( '' !== $r[0] && false !== stripos( $haystack, $r[0] ) ) {
				return $r[1];
			}
		}
		return '';
	}

	public function block( string $html ): string {
		if ( strlen( $html ) < 255 || false === stripos( $html, '</html>' ) ) {
			return $html;
		}
		return self::rewrite( $html, self::rules( 'advanced' === Settings::get( 'consent_gcm' ) ) );
	}

	public static function rewrite( string $html, array $rules ): string {
		$html = (string) preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			static function ( $m ) use ( $rules ) {
				$attrs = $m[1];
				if ( preg_match( '/\sdata-tseo-cat=|\sdata-no-consent|id=["\']tseo-consent-cfg/i', ' ' . $attrs ) || preg_match( '/\stype=["\'](?!text\/javascript|application\/javascript|module)[^"\']*["\']/i', ' ' . $attrs ) ) {
					return $m[0];
				}
				$has_src = preg_match( '/\ssrc=(["\'])(.*?)\1/is', ' ' . $attrs, $src );
				$cat     = self::category_of( $has_src ? $src[2] : $m[2], $rules );
				if ( '' === $cat ) {
					return $m[0];
				}
				$module = (bool) preg_match( '/\stype=["\']module["\']/i', ' ' . $attrs );
				$attrs  = (string) preg_replace( '/\stype=(["\'])[^"\']*\1/i', '', ' ' . $attrs );
				$attrs  = (string) preg_replace( '/\ssrc=(["\'])/i', ' data-tseo-src=$1', $attrs );
				$attrs  = (string) preg_replace( '/^\s+/', ' ', $attrs );
				return '<script type="text/plain" data-tseo-cat="' . $cat . '"' . ( $module ? ' data-tseo-type="module"' : '' ) . rtrim( $attrs ) . '>' . $m[2] . '</script>';
			},
			$html
		);
		return (string) preg_replace_callback(
			'#<iframe\b([^>]*)>#i',
			static function ( $m ) use ( $rules ) {
				if ( false !== stripos( $m[1], 'data-tseo-cat' ) || ! preg_match( '/\ssrc=(["\'])(.*?)\1/is', ' ' . $m[1], $src ) ) {
					return $m[0];
				}
				$cat = self::category_of( $src[2], $rules );
				if ( '' === $cat ) {
					return $m[0];
				}
				$attrs = (string) preg_replace( '/^\s+/', ' ', (string) preg_replace( '/\ssrc=(["\'])/i', ' data-tseo-src=$1', ' ' . $m[1] ) );
				return '<iframe data-tseo-cat="' . $cat . '"' . rtrim( $attrs ) . '>';
			},
			$html
		);
	}

	/* ------------------------------------------------------------ Region and log (AJAX) */

	public static function country(): string {
		foreach ( array( 'HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_APPENGINE_COUNTRY', 'GEOIP_COUNTRY_CODE', 'HTTP_X_VERCEL_IP_COUNTRY' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$c = strtoupper( substr( sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ), 0, 2 ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				if ( preg_match( '/^[A-Z]{2}$/', $c ) && 'XX' !== $c && 'T1' !== $c ) {
					return $c;
				}
			}
		}
		return '';
	}

	public static function region_of( string $country ): string {
		$eu = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE IS LI NO CH';
		$latam = 'MX BR AR CL CO PE UY PY BO EC VE CR PA DO GT HN SV NI CU PR';
		if ( in_array( $country, explode( ' ', $eu ), true ) ) {
			return 'eu';
		}
		if ( in_array( $country, array( 'GB', 'GG', 'JE', 'IM' ), true ) ) {
			return 'uk';
		}
		if ( 'US' === $country ) {
			return 'us';
		}
		return in_array( $country, explode( ' ', $latam ), true ) ? 'latam' : '';
	}

	public static function ajax_geo(): void {
		nocache_headers();
		wp_send_json_success( array( 'r' => self::region_of( self::country() ) ) );
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tseo_consent';
	}

	private static function ip_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/** Records a choice and removes the cookies the visitor did not accept (including HttpOnly ones). */
	public static function ajax_log(): void {
		nocache_headers();
		$cats   = isset( $_POST['cats'] ) ? preg_replace( '/[^pnsm]/', '', sanitize_text_field( wp_unslash( $_POST['cats'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$choice = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$choice = in_array( $choice, array( 'all', 'none', 'custom', 'optout' ), true ) ? $choice : 'custom';
		$ver    = isset( $_POST['v'] ) ? (int) $_POST['v'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$region = isset( $_POST['region'] ) ? sanitize_key( wp_unslash( $_POST['region'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$region = isset( self::REGIONS[ $region ] ) ? $region : '';
		$url    = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		$allowed = array( 'necessary' => true, 'preferences' => false !== strpos( $cats, 'p' ), 'statistics' => false !== strpos( $cats, 's' ), 'marketing' => false !== strpos( $cats, 'm' ) );
		foreach ( self::catalogue() as $name => $e ) {
			$cat = $e['c'] ?? '';
			if ( empty( $e['x'] ) || empty( $cat ) || ! empty( $allowed[ $cat ] ) ) {
				continue;
			}
			foreach ( array_keys( $_COOKIE ) as $have ) { // phpcs:ignore WordPress.Security.NonceVerification
				if ( fnmatch( (string) $name, (string) $have ) ) {
					foreach ( array_unique( array( '', (string) wp_parse_url( home_url(), PHP_URL_HOST ), '.' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) as $domain ) {
						setcookie( (string) $have, '', time() - DAY_IN_SECONDS, '/', $domain ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					}
				}
			}
		}
		$limit = 'tseo_cl_' . substr( self::ip_hash(), 0, 16 );
		$n     = (int) get_transient( $limit );
		if ( Settings::get( 'consent_log' ) && $n < 20 ) {
			set_transient( $limit, $n + 1, MINUTE_IN_SECONDS );
			global $wpdb;
			$wpdb->insert( self::table(), array( 'created' => current_time( 'mysql', true ), 'choice' => $choice, 'cats' => substr( $cats, 0, 4 ), 'ver' => $ver, 'region' => $region, 'url' => substr( $url, 0, 255 ), 'ip_hash' => self::ip_hash() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( 1 === wp_rand( 1, 40 ) ) {
				$days = max( 30, (int) Settings::get( 'consent_log_days' ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
			}
		}
		wp_send_json_success();
	}
}
