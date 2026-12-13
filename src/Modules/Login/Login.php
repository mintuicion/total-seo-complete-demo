<?php
namespace TotalSEO\Modules\Login;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Locks an IP address after repeated failed logins. State lives in transients
 * that expire by themselves: no table, no scheduled task.
 */
final class Login {

	public const LOG = 'tseo_login_locks';

	public function register(): void {
		add_filter( 'authenticate', array( $this, 'check' ), 30, 2 ); // After core has checked the password.
		add_action( 'wp_login_failed', array( $this, 'failed' ) );
		add_action( 'wp_login', array( $this, 'success' ) );
	}

	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( Settings::get( 'login_trust_proxy' ) ) { // Only when the site really is behind a proxy or CDN that sets these headers.
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ) as $h ) {
				if ( ! empty( $_SERVER[ $h ] ) ) {
					$ip = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) )[0] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
					break;
				}
			}
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	private static function key( string $type, string $ip ): string {
		return 'tseo_l' . $type . '_' . md5( $ip );
	}

	public static function is_locked( string $ip ): bool {
		return '' !== $ip && false !== get_transient( self::key( 'k', $ip ) );
	}

	public static function unlock( string $ip ): void {
		delete_transient( self::key( 'k', $ip ) );
		delete_transient( self::key( 'a', $ip ) );
	}

	private function whitelisted( string $ip ): bool {
		return in_array( $ip, (array) preg_split( '/[\s,]+/', (string) Settings::get( 'login_whitelist' ), -1, PREG_SPLIT_NO_EMPTY ), true );
	}

	public function check( $user, $username ) {
		$ip = self::ip();
		if ( '' !== (string) $username && self::is_locked( $ip ) && ! $this->whitelisted( $ip ) ) {
			/* translators: %d: minutes */
			return new \WP_Error( 'tseo_locked', sprintf( __( 'Too many failed attempts. Try again in %d minutes.', 'total-seo' ), max( 1, (int) Settings::get( 'login_minutes' ) ) ) );
		}
		return $user;
	}

	public function failed( $username ): void {
		$ip = self::ip();
		if ( '' === $ip || $this->whitelisted( $ip ) || self::is_locked( $ip ) ) {
			return;
		}
		$n = (int) get_transient( self::key( 'a', $ip ) ) + 1;
		if ( $n >= max( 1, (int) Settings::get( 'login_attempts' ) ) ) {
			set_transient( self::key( 'k', $ip ), time(), max( 1, (int) Settings::get( 'login_minutes' ) ) * MINUTE_IN_SECONDS );
			delete_transient( self::key( 'a', $ip ) );
			$log = get_option( self::LOG, array() );
			$log = is_array( $log ) ? $log : array();
			array_unshift( $log, array( 'ip' => $ip, 'time' => time(), 'user' => mb_substr( sanitize_user( (string) $username ), 0, 60 ) ) );
			update_option( self::LOG, array_slice( $log, 0, 30 ), false );
			return;
		}
		set_transient( self::key( 'a', $ip ), $n, 15 * MINUTE_IN_SECONDS );
	}

	public function success(): void {
		delete_transient( self::key( 'a', self::ip() ) );
	}
}
