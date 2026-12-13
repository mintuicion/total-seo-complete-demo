<?php
namespace TotalSEO\Modules\Tools;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Optional HTTP security headers, each one a switch. Nothing is sent unless it is set. */
final class Headers {

	public static function active(): bool {
		foreach ( array( 'sec_hsts', 'sec_nosniff', 'sec_frame', 'sec_referrer', 'sec_permissions', 'sec_csp' ) as $k ) {
			if ( ! empty( Settings::get( $k ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function register(): void {
		if ( self::active() ) {
			add_action( 'send_headers', array( __CLASS__, 'send' ) );
		}
	}

	/** @return array<string,string> */
	public static function build( array $s, bool $https ): array {
		$h = array();
		if ( ! empty( $s['sec_hsts'] ) && $https ) {
			$h['Strict-Transport-Security'] = 'max-age=31536000';
		}
		if ( ! empty( $s['sec_nosniff'] ) ) {
			$h['X-Content-Type-Options'] = 'nosniff';
		}
		if ( in_array( $s['sec_frame'] ?? '', array( 'SAMEORIGIN', 'DENY' ), true ) ) {
			$h['X-Frame-Options'] = $s['sec_frame'];
		}
		if ( '' !== ( $s['sec_referrer'] ?? '' ) && preg_match( '/^[a-z-]+$/', $s['sec_referrer'] ) ) {
			$h['Referrer-Policy'] = $s['sec_referrer'];
		}
		if ( '' !== trim( (string) ( $s['sec_permissions'] ?? '' ) ) ) {
			$h['Permissions-Policy'] = preg_replace( '/[\r\n]+/', ' ', trim( $s['sec_permissions'] ) );
		}
		if ( '' !== trim( (string) ( $s['sec_csp'] ?? '' ) ) ) {
			$h['Content-Security-Policy'] = preg_replace( '/[\r\n]+/', ' ', trim( $s['sec_csp'] ) );
		}
		return $h;
	}

	public static function send(): void {
		foreach ( self::build( Settings::all(), is_ssl() ) as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}
}
