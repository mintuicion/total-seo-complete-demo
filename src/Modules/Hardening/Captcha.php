<?php
namespace TotalSEO\Modules\Hardening;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Shared CAPTCHA widget and server check (Turnstile, hCaptcha, reCAPTCHA) for comments and login screens. */
final class Captcha {

	private const FIELD = array( 'turnstile' => 'cf-turnstile-response', 'recaptcha' => 'g-recaptcha-response', 'hcaptcha' => 'h-captcha-response' );
	private const CLS   = array( 'turnstile' => 'cf-turnstile', 'recaptcha' => 'g-recaptcha', 'hcaptcha' => 'h-captcha' );
	private const JS    = array( 'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/api.js', 'recaptcha' => 'https://www.google.com/recaptcha/api.js', 'hcaptcha' => 'https://js.hcaptcha.com/1/api.js' );
	private const API   = array( 'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify', 'hcaptcha' => 'https://api.hcaptcha.com/siteverify' );

	public static function ready(): bool {
		return isset( self::CLS[ (string) Settings::get( 'cap_type' ) ] ) && '' !== trim( (string) Settings::get( 'cap_site' ) ) && '' !== trim( (string) Settings::get( 'cap_secret' ) );
	}

	/** The widget markup. data-no-consent keeps the cookie banner from blocking a security check. */
	public static function html(): string {
		if ( ! self::ready() ) {
			return '';
		}
		$t = (string) Settings::get( 'cap_type' );
		return '<div class="' . esc_attr( self::CLS[ $t ] ) . '" data-sitekey="' . esc_attr( (string) Settings::get( 'cap_site' ) ) . '"></div><script src="' . esc_url( self::JS[ $t ] ) . '" async defer data-no-consent></script>';
	}

	/** True when the visitor passed. Fails closed: if the service cannot be reached, nobody passes. */
	public static function verify( string $ip ): bool {
		if ( ! self::ready() ) {
			return true; // Not configured: do not lock people out.
		}
		$t    = (string) Settings::get( 'cap_type' );
		$resp = isset( $_POST[ self::FIELD[ $t ] ] ) && is_string( $_POST[ self::FIELD[ $t ] ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD[ $t ] ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the host form has its own nonce or none; this is an anti-bot token.
		if ( '' === $resp ) {
			return false;
		}
		$r = wp_remote_post( self::API[ $t ], array( 'timeout' => 8, 'body' => array( 'secret' => (string) Settings::get( 'cap_secret' ), 'response' => $resp, 'remoteip' => $ip ) ) );
		if ( is_wp_error( $r ) ) {
			return false;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return is_array( $j ) && ! empty( $j['success'] );
	}
}
