<?php
namespace TotalSEO\Modules\Consent;

defined( 'ABSPATH' ) || exit;

/** Built-in knowledge about common cookies and the services that set them. */
final class Known {

	public const CATS = array( 'necessary', 'preferences', 'statistics', 'marketing' );

	/** Cookies that belong to the WordPress admin and never reach visitors: never catalogued. */
	public static function ignored( string $name ): bool {
		return (bool) preg_match( '/^(wordpress_(?!test)|wordpress_logged_in_|wordpress_sec_|wp-settings|wp_lang$|wordpress_test_cookie|tseo_scan)/', $name );
	}

	private static function dur( string $key ): string {
		$d = array(
			'session' => __( 'Session', 'total-seo' ),
			'1m'      => __( '1 minute', 'total-seo' ),
			'30m'     => __( '30 minutes', 'total-seo' ),
			'1d'      => __( '1 day', 'total-seo' ),
			'2d'      => __( '2 days', 'total-seo' ),
			'10d'     => __( '10 days', 'total-seo' ),
			'3mo'     => __( '3 months', 'total-seo' ),
			'6mo'     => __( '6 months', 'total-seo' ),
			'1y'      => __( '1 year', 'total-seo' ),
			'13mo'    => __( '13 months', 'total-seo' ),
			'2y'      => __( '2 years', 'total-seo' ),
		);
		return $d[ $key ] ?? $key;
	}

	/** @return array<int,array{0:string,1:string,2:string,3:string,4:string}> pattern, provider, category, duration, purpose */
	public static function cookies(): array {
		$ga  = __( 'Tells visitors apart to produce anonymous statistics about how the site is used.', 'total-seo' );
		$ads = __( 'Used to show relevant advertising and to measure how well campaigns work.', 'total-seo' );
		$wc  = __( 'Keeps the shopping cart and checkout working.', 'total-seo' );
		return array(
			array( '_ga', 'Google Analytics', 'statistics', self::dur( '2y' ), $ga ),
			array( '_ga_*', 'Google Analytics', 'statistics', self::dur( '2y' ), __( 'Keeps the state of a visit to produce anonymous statistics.', 'total-seo' ) ),
			array( '_gid', 'Google Analytics', 'statistics', self::dur( '1d' ), $ga ),
			array( '_gat', 'Google Analytics', 'statistics', self::dur( '1m' ), __( 'Limits how many requests are sent to Google Analytics.', 'total-seo' ) ),
			array( '_gat_*', 'Google Analytics', 'statistics', self::dur( '1m' ), __( 'Limits how many requests are sent to Google Analytics.', 'total-seo' ) ),
			array( '_gcl_au', 'Google Ads', 'marketing', self::dur( '3mo' ), $ads ),
			array( '_gcl_aw', 'Google Ads', 'marketing', self::dur( '3mo' ), $ads ),
			array( '_gcl_dc', 'Google Ads', 'marketing', self::dur( '3mo' ), $ads ),
			array( '_gac_*', 'Google Ads', 'marketing', self::dur( '3mo' ), $ads ),
			array( 'IDE', 'Google DoubleClick', 'marketing', self::dur( '13mo' ), $ads ),
			array( 'test_cookie', 'Google DoubleClick', 'marketing', self::dur( '1d' ), __( 'Checks whether the browser accepts cookies.', 'total-seo' ) ),
			array( 'NID', 'Google', 'marketing', self::dur( '6mo' ), __( 'Stores preferences and shows personalised ads in Google services.', 'total-seo' ) ),
			array( '1P_JAR', 'Google', 'marketing', self::dur( '1m' ), $ads ),
			array( 'AEC', 'Google', 'necessary', self::dur( '6mo' ), __( 'Protects against abuse and spam.', 'total-seo' ) ),
			array( 'SOCS', 'Google', 'necessary', self::dur( '13mo' ), __( 'Stores the choice about cookies in Google services.', 'total-seo' ) ),
			array( 'CONSENT', 'Google', 'necessary', self::dur( '2y' ), __( 'Stores the choice about cookies in Google services.', 'total-seo' ) ),
			array( '_GRECAPTCHA', 'Google reCAPTCHA', 'necessary', self::dur( '6mo' ), __( 'Tells humans from bots to protect forms.', 'total-seo' ) ),
			array( '_fbp', 'Meta (Facebook)', 'marketing', self::dur( '3mo' ), $ads ),
			array( '_fbc', 'Meta (Facebook)', 'marketing', self::dur( '3mo' ), $ads ),
			array( 'fr', 'Meta (Facebook)', 'marketing', self::dur( '3mo' ), $ads ),
			array( 'VISITOR_INFO1_LIVE', 'YouTube', 'marketing', self::dur( '6mo' ), __( 'Estimates bandwidth to choose the video quality, and tracks views.', 'total-seo' ) ),
			array( 'VISITOR_PRIVACY_METADATA', 'YouTube', 'marketing', self::dur( '6mo' ), __( 'Stores the cookie choice for YouTube videos.', 'total-seo' ) ),
			array( 'YSC', 'YouTube', 'marketing', self::dur( 'session' ), __( 'Keeps an anonymous ID to count video views.', 'total-seo' ) ),
			array( 'yt-remote-*', 'YouTube', 'marketing', self::dur( 'session' ), __( 'Stores the video player preferences.', 'total-seo' ) ),
			array( 'yt.innertube::*', 'YouTube', 'marketing', self::dur( 'session' ), __( 'Stores the video player preferences.', 'total-seo' ) ),
			array( 'vuid', 'Vimeo', 'marketing', self::dur( '2y' ), __( 'Collects statistics about videos watched.', 'total-seo' ) ),
			array( '_hjSessionUser_*', 'Hotjar', 'statistics', self::dur( '1y' ), __( 'Identifies a visitor to analyse behaviour anonymously.', 'total-seo' ) ),
			array( '_hjSession_*', 'Hotjar', 'statistics', self::dur( '30m' ), __( 'Keeps the state of a visit to analyse behaviour anonymously.', 'total-seo' ) ),
			array( '_hjid', 'Hotjar', 'statistics', self::dur( '1y' ), __( 'Identifies a visitor to analyse behaviour anonymously.', 'total-seo' ) ),
			array( '_hj*', 'Hotjar', 'statistics', self::dur( '1d' ), __( 'Helps analyse behaviour anonymously.', 'total-seo' ) ),
			array( '_clck', 'Microsoft Clarity', 'statistics', self::dur( '1y' ), __( 'Identifies a visitor to analyse behaviour anonymously.', 'total-seo' ) ),
			array( '_clsk', 'Microsoft Clarity', 'statistics', self::dur( '1d' ), __( 'Links page views of a visit together.', 'total-seo' ) ),
			array( 'CLID', 'Microsoft Clarity', 'statistics', self::dur( '1y' ), __( 'Identifies a visitor to analyse behaviour anonymously.', 'total-seo' ) ),
			array( 'MUID', 'Microsoft', 'marketing', self::dur( '13mo' ), $ads ),
			array( '_uetsid', 'Microsoft Advertising', 'marketing', self::dur( '1d' ), $ads ),
			array( '_uetvid', 'Microsoft Advertising', 'marketing', self::dur( '13mo' ), $ads ),
			array( '_pin_unauth', 'Pinterest', 'marketing', self::dur( '1y' ), $ads ),
			array( '_ttp', 'TikTok', 'marketing', self::dur( '13mo' ), $ads ),
			array( '_tt_enable_cookie', 'TikTok', 'marketing', self::dur( '13mo' ), $ads ),
			array( 'li_sugr', 'LinkedIn', 'marketing', self::dur( '3mo' ), $ads ),
			array( 'bcookie', 'LinkedIn', 'marketing', self::dur( '1y' ), $ads ),
			array( 'lidc', 'LinkedIn', 'marketing', self::dur( '1d' ), __( 'Routes requests to the right server.', 'total-seo' ) ),
			array( 'UserMatchHistory', 'LinkedIn', 'marketing', self::dur( '1m' ), $ads ),
			array( 'personalization_id', 'X (Twitter)', 'marketing', self::dur( '2y' ), $ads ),
			array( '__stripe_mid', 'Stripe', 'necessary', self::dur( '1y' ), __( 'Helps prevent fraud in payments.', 'total-seo' ) ),
			array( '__stripe_sid', 'Stripe', 'necessary', self::dur( '30m' ), __( 'Helps prevent fraud in payments.', 'total-seo' ) ),
			array( '__cf_bm', 'Cloudflare', 'necessary', self::dur( '30m' ), __( 'Tells humans from bots to protect the site.', 'total-seo' ) ),
			array( 'cf_clearance', 'Cloudflare', 'necessary', self::dur( '1y' ), __( 'Remembers that a visitor passed the security check.', 'total-seo' ) ),
			array( 'PHPSESSID', '', 'necessary', self::dur( 'session' ), __( 'Keeps the visit together while you move around the site.', 'total-seo' ) ),
			array( 'wp_woocommerce_session_*', 'WooCommerce', 'necessary', self::dur( '2d' ), $wc ),
			array( 'woocommerce_items_in_cart', 'WooCommerce', 'necessary', self::dur( 'session' ), $wc ),
			array( 'woocommerce_cart_hash', 'WooCommerce', 'necessary', self::dur( 'session' ), $wc ),
			array( 'woocommerce_recently_viewed', 'WooCommerce', 'preferences', self::dur( 'session' ), __( 'Remembers the products you looked at.', 'total-seo' ) ),
			array( 'store_notice*', 'WooCommerce', 'preferences', self::dur( 'session' ), __( 'Remembers that you closed the store notice.', 'total-seo' ) ),
			array( 'comment_author_*', 'WordPress', 'preferences', self::dur( '1y' ), __( 'Remembers your name and e-mail when you comment.', 'total-seo' ) ),
			array( 'wp-postpass_*', 'WordPress', 'necessary', self::dur( '10d' ), __( 'Remembers the password of a protected post.', 'total-seo' ) ),
			array( 'pll_language', 'Polylang', 'preferences', self::dur( '1y' ), __( 'Remembers the language you chose.', 'total-seo' ) ),
			array( 'wp-wpml_current_language', 'WPML', 'preferences', self::dur( '1d' ), __( 'Remembers the language you chose.', 'total-seo' ) ),
			array( 'tseo_consent', 'Total SEO', 'necessary', self::dur( '1y' ), __( 'Stores your cookie choices.', 'total-seo' ) ),
			array( 'tseo_*', 'Total SEO', 'necessary', self::dur( 'session' ), __( 'Keeps the site working.', 'total-seo' ) ),
		);
	}

	/** @return array{0:string,1:string,2:string,3:string}|null provider, category, duration, purpose */
	public static function lookup( string $name ): ?array {
		foreach ( self::cookies() as $row ) {
			if ( fnmatch( $row[0], $name ) ) {
				return array( $row[1], $row[2], $row[3], $row[4] );
			}
		}
		return null;
	}

	/** Same as lookup() but also returns the matching pattern. @return array{0:string,1:string,2:string,3:string,4:string}|null */
	public static function find( string $name ): ?array {
		foreach ( self::cookies() as $row ) {
			if ( fnmatch( $row[0], $name ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Services that load scripts or frames and set cookies. Matched against script/iframe addresses and,
	 * for inline code, against the keywords. @return array<int,array{0:string,1:string,2:string,3:string[]}>
	 */
	public static function services(): array {
		return array(
			array( 'google-analytics.com', 'Google Analytics', 'statistics', array( 'google-analytics.com', 'analytics.google.com', 'ga(\'create\'', '_gaq' ) ),
			array( 'googletagmanager.com', 'Google Tag Manager', 'statistics', array( 'googletagmanager.com', 'gtag(', 'gtm.start' ) ),
			array( 'doubleclick.net', 'Google DoubleClick', 'marketing', array( 'doubleclick.net', 'googleadservices.com', 'googlesyndication.com' ) ),
			array( 'googleadservices.com', 'Google Ads', 'marketing', array() ),
			array( 'googlesyndication.com', 'Google AdSense', 'marketing', array() ),
			array( 'connect.facebook.net', 'Meta Pixel', 'marketing', array( 'connect.facebook.net', 'fbq(', 'facebook.com/tr' ) ),
			array( 'facebook.com/tr', 'Meta Pixel', 'marketing', array() ),
			array( 'static.hotjar.com', 'Hotjar', 'statistics', array( 'static.hotjar.com', 'hj(' ) ),
			array( 'clarity.ms', 'Microsoft Clarity', 'statistics', array( 'clarity.ms', 'clarity(' ) ),
			array( 'bat.bing.com', 'Microsoft Advertising', 'marketing', array( 'bat.bing.com', 'uetq' ) ),
			array( 'snap.licdn.com', 'LinkedIn Insight', 'marketing', array( 'snap.licdn.com', '_linkedin_partner_id' ) ),
			array( 'analytics.tiktok.com', 'TikTok Pixel', 'marketing', array( 'analytics.tiktok.com', 'ttq.' ) ),
			array( 'static.ads-twitter.com', 'X (Twitter) Ads', 'marketing', array( 'static.ads-twitter.com', 'twq(' ) ),
			array( 's.pinimg.com', 'Pinterest Tag', 'marketing', array( 's.pinimg.com', 'pintrk(' ) ),
			array( 'js.hs-scripts.com', 'HubSpot', 'marketing', array( 'js.hs-scripts.com', 'hs-analytics' ) ),
			array( 'youtube.com/embed', 'YouTube', 'marketing', array() ),
			array( 'youtube-nocookie.com', 'YouTube', 'marketing', array() ),
			array( 'player.vimeo.com', 'Vimeo', 'marketing', array() ),
			array( 'platform.twitter.com', 'X (Twitter)', 'marketing', array() ),
			array( 'platform.x.com', 'X (Twitter)', 'marketing', array() ),
			array( 'instagram.com/embed', 'Instagram', 'marketing', array() ),
			array( 'embed.tiktok.com', 'TikTok', 'marketing', array() ),
			array( 'google.com/maps/embed', 'Google Maps', 'marketing', array() ),
			array( 'open.spotify.com/embed', 'Spotify', 'marketing', array() ),
		);
	}

	public static function category_labels(): array {
		return array(
			'necessary'   => array( __( 'Necessary', 'total-seo' ), __( 'Needed for the site to work (security, shopping cart, saving your choices). They cannot be turned off.', 'total-seo' ) ),
			'preferences' => array( __( 'Preferences', 'total-seo' ), __( 'Remember your settings, such as language or the details you type in forms.', 'total-seo' ) ),
			'statistics'  => array( __( 'Statistics', 'total-seo' ), __( 'Help us understand how visitors use the site, without identifying anyone.', 'total-seo' ) ),
			'marketing'   => array( __( 'Marketing', 'total-seo' ), __( 'Used to show relevant advertising and to measure campaigns.', 'total-seo' ) ),
		);
	}
}
