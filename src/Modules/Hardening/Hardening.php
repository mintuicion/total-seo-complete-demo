<?php
namespace TotalSEO\Modules\Hardening;

use TotalSEO\Modules\Login\Login;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Small, cheap hardening switches. Each one hooks only when it is on. */
final class Hardening {

	public function register(): void {
		$s = Settings::all();
		if ( ! empty( $s['hd_file_edit'] ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}
		if ( ! empty( $s['hd_app_pass'] ) ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
		if ( ! empty( $s['hd_enum_author'] ) && ! is_admin() ) {
			add_action( 'init', array( $this, 'block_author_query' ), 1 );
		}
		if ( ! empty( $s['hd_rest_users'] ) ) {
			add_filter( 'rest_endpoints', array( $this, 'rest_users' ) );
		}
		if ( ! empty( $s['hd_generic_errors'] ) ) {
			add_filter( 'login_errors', array( $this, 'generic_error' ) );
		}
		if ( ! empty( $s['hd_login_alert'] ) ) {
			add_action( 'wp_login', array( $this, 'alert' ), 10, 2 );
		}
		if ( Captcha::ready() ) {
			if ( ! empty( $s['hd_captcha_login'] ) ) {
				add_action( 'login_form', array( $this, 'widget' ) );
				add_filter( 'authenticate', array( $this, 'check_login' ), 30, 2 );
			}
			if ( ! empty( $s['hd_captcha_register'] ) ) {
				add_action( 'register_form', array( $this, 'widget' ) );
				add_filter( 'registration_errors', array( $this, 'check_register' ) );
			}
			if ( ! empty( $s['hd_captcha_reset'] ) ) {
				add_action( 'lostpassword_form', array( $this, 'widget' ) );
				add_action( 'lostpassword_post', array( $this, 'check_reset' ) );
			}
		}
	}

	public function block_author_query(): void {
		if ( isset( $_GET['author'] ) && ! is_user_logged_in() && ( is_numeric( $_GET['author'] ) || '' === $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public function rest_users( $endpoints ) {
		if ( ! is_user_logged_in() && is_array( $endpoints ) ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}

	public function generic_error( $error ) {
		if ( isset( $_POST['log'] ) && is_string( $error ) && '' !== $error ) { // phpcs:ignore WordPress.Security.NonceVerification
			return esc_html__( 'Incorrect login details.', 'total-seo' );
		}
		return $error;
	}

	/** @param \WP_User $user */
	public function alert( string $login, $user ): void {
		if ( ! $user instanceof \WP_User || ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		$ip  = Login::ip();
		$key = 'tseo_la_' . md5( $user->ID . '|' . $ip );
		if ( get_transient( $key ) ) {
			return; // Same person from the same place: once a month is enough.
		}
		set_transient( $key, 1, 30 * DAY_IN_SECONDS );
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Administrator login', 'total-seo' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$body    = sprintf(
			/* translators: 1: user name, 2: IP address, 3: browser, 4: date */
			__( "The administrator %1\$s just logged in.\n\nAddress: %2\$s\nBrowser: %3\$s\nTime: %4\$s\n\nIf it was not you, change the password now.", 'total-seo' ),
			$login,
			'' !== $ip ? $ip : '?',
			$ua,
			wp_date( 'Y-m-d H:i:s' )
		);
		wp_mail( get_option( 'admin_email' ), $subject, $body );
	}

	public function widget(): void {
		echo '<div style="margin:0 0 16px">' . Captcha::html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}

	/** Only the login form posts "log"; XML-RPC, REST and cookies are not affected. */
	public function check_login( $user, $username ) {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['log'] ) || is_wp_error( $user ) && 'empty_username' === $user->get_error_code() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return $user;
		}
		if ( ! Captcha::verify( Login::ip() ) ) {
			return new \WP_Error( 'tseo_captcha', esc_html__( 'Please complete the security check.', 'total-seo' ) );
		}
		return $user;
	}

	public function check_register( $errors ) {
		if ( $errors instanceof \WP_Error && ! Captcha::verify( Login::ip() ) ) {
			$errors->add( 'tseo_captcha', esc_html__( 'Please complete the security check.', 'total-seo' ) );
		}
		return $errors;
	}

	public function check_reset( $errors ): void {
		if ( $errors instanceof \WP_Error && ! Captcha::verify( Login::ip() ) ) {
			$errors->add( 'tseo_captcha', esc_html__( 'Please complete the security check.', 'total-seo' ) );
		}
	}
}
