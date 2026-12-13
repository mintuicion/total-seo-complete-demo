<?php
namespace TotalSEO\Modules\Comments;

use TotalSEO\Modules\Hardening\Captcha;
use TotalSEO\Modules\Login\Login;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Comment anti-spam that runs on the server with no outside service: a hidden trap field,
 * a signed time check, a link limit, blocked words, a rate limit per visitor and an optional CAPTCHA.
 * Logged-in users are trusted and skip every check.
 */
final class Comments {

	public function register(): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		add_action( 'comment_form_after_fields', array( $this, 'fields' ) );
		add_filter( 'preprocess_comment', array( $this, 'check' ), 1 );
		if ( Settings::get( 'cm_no_url' ) ) {
			add_filter( 'comment_form_default_fields', static function ( array $f ): array {
				unset( $f['url'] );
				return $f;
			} );
		}
		if ( (int) Settings::get( 'cm_close_days' ) > 0 ) {
			add_filter( 'comments_open', array( $this, 'maybe_close' ), 20, 2 );
		}
	}

	public static function token( int $post ): string {
		$ts = time();
		return $ts . '.' . substr( hash_hmac( 'sha256', 'c|' . $post . '|' . $ts, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/** True if genuine and issued between $min seconds and 30 days ago (pages may sit in a page cache). */
	public static function token_ok( int $post, string $token, int $min ): bool {
		if ( ! preg_match( '/^(\d{9,11})\.([a-f0-9]{20})$/', $token, $m ) ) {
			return false;
		}
		$age = time() - (int) $m[1];
		return hash_equals( substr( hash_hmac( 'sha256', 'c|' . $post . '|' . $m[1], wp_salt( 'nonce' ) ), 0, 20 ), $m[2] ) && $age >= $min && $age <= 30 * DAY_IN_SECONDS;
	}

	public function fields(): void {
		$post = (int) get_the_ID();
		if ( Settings::get( 'cm_honeypot' ) ) {
			echo '<p class="tseo-cm-hp" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'total-seo' ) . '<input type="text" name="tseo_cm_hp" value="" tabindex="-1" autocomplete="off" /></label></p>';
		}
		if ( Settings::get( 'cm_time' ) ) {
			echo '<input type="hidden" name="tseo_cm_t" value="' . esc_attr( self::token( $post ) ) . '" />';
		}
		if ( Settings::get( 'cm_captcha' ) ) {
			echo '<div class="tseo-cm-cap">' . Captcha::html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- markup built from escaped parts.
		}
	}

	private static function reject( string $why ): void {
		wp_die( esc_html( $why ), esc_html__( 'Comment not sent', 'total-seo' ), array( 'response' => 403, 'back_link' => true ) );
	}

	/** @param array<string,mixed> $c Comment data. */
	public function check( array $c ): array {
		if ( is_user_logged_in() || in_array( $c['comment_type'] ?? '', array( 'pingback', 'trackback' ), true ) ) {
			return $c;
		}
		$post = (int) ( $c['comment_post_ID'] ?? 0 );
		$s    = Settings::all();
		if ( ! empty( $s['cm_honeypot'] ) && ! empty( $_POST['tseo_cm_hp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- anti-bot checks, WordPress validates the rest.
			self::reject( __( 'Your comment looks like spam.', 'total-seo' ) );
		}
		if ( ! empty( $s['cm_time'] ) ) {
			$t = isset( $_POST['tseo_cm_t'] ) && is_string( $_POST['tseo_cm_t'] ) ? wp_unslash( $_POST['tseo_cm_t'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
			if ( ! self::token_ok( $post, $t, max( 1, (int) $s['cm_min_seconds'] ) ) ) {
				self::reject( __( 'Please wait a moment and try again.', 'total-seo' ) );
			}
		}
		$ip = Login::ip();
		if ( ! empty( $s['cm_captcha'] ) && ! Captcha::verify( $ip ) ) {
			self::reject( __( 'Please complete the security check.', 'total-seo' ) );
		}
		$text = (string) ( $c['comment_content'] ?? '' ) . ' ' . (string) ( $c['comment_author'] ?? '' ) . ' ' . (string) ( $c['comment_author_url'] ?? '' );
		if ( (int) $s['cm_max_links'] >= 0 && preg_match_all( '#https?://|www\.#i', $text ) > (int) $s['cm_max_links'] ) {
			self::reject( __( 'Your comment contains too many links.', 'total-seo' ) );
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['cm_blocklist'] ) ?: array() as $w ) {
			$w = trim( $w );
			if ( '' !== $w && false !== mb_stripos( $text, $w ) ) {
				self::reject( __( 'Your comment looks like spam.', 'total-seo' ) );
			}
		}
		if ( (int) $s['cm_rate'] > 0 && '' !== $ip ) {
			$key = 'tseo_cr_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 16 );
			$n   = (int) get_transient( $key );
			if ( $n >= (int) $s['cm_rate'] ) {
				self::reject( __( 'Too many messages from your connection. Please try again later.', 'total-seo' ) );
			}
			set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		}
		return $c;
	}

	public function maybe_close( $open, $post_id ) {
		if ( ! $open ) {
			return $open;
		}
		$t = (int) get_post_time( 'U', true, $post_id );
		return $t && ( time() - $t ) > (int) Settings::get( 'cm_close_days' ) * DAY_IN_SECONDS ? false : $open;
	}
}
