<?php
namespace TotalSEO\Admin;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Export and import of Total SEO settings (no secrets) to move a configuration between sites. */
final class SettingsIO {

	private const FORMAT = 'total-seo-settings';
	/** Never exported and never overwritten by an import. */
	private const SECRET = array( 'mail_pass', 'ai_key', 'google_sa', 'google_psi_key', 'indexnow_key', 'mail_user' );

	public function register(): void {
		add_action( 'admin_post_tseo_export', array( $this, 'export' ) );
		add_action( 'admin_post_tseo_import_file', array( $this, 'import' ) );
	}

	private function guard( string $nonce ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	public function export(): void {
		$this->guard( 'tseo_export' );
		$data = array_diff_key( Settings::all(), array_flip( self::SECRET ) );
		$json = wp_json_encode( array( 'format' => self::FORMAT, 'version' => TSEO_VERSION, 'settings' => $data ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="total-seo-settings-' . gmdate( 'Ymd' ) . '.json"' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/** Keeps only known keys whose type matches the default. @return array<string,mixed> */
	public static function clean( array $incoming, array $defaults ): array {
		$out = array();
		foreach ( $incoming as $k => $v ) {
			if ( ! array_key_exists( $k, $defaults ) || in_array( $k, self::SECRET, true ) ) {
				continue;
			}
			$d = $defaults[ $k ];
			if ( is_array( $d ) ) {
				if ( ! is_array( $v ) ) {
					continue;
				}
				$out[ $k ] = $d && array_keys( $d ) !== range( 0, count( $d ) - 1 ) ? self::clean( $v, $d ) : self::scalars( $v );
			} elseif ( is_int( $d ) || is_bool( $d ) ) {
				if ( is_numeric( $v ) || is_bool( $v ) ) {
					$out[ $k ] = (int) $v;
				}
			} elseif ( is_string( $d ) ) {
				if ( is_scalar( $v ) ) {
					$out[ $k ] = (string) $v;
				}
			}
		}
		return $out;
	}

	private static function scalars( array $a ): array {
		return array_map( static fn( $v ) => is_scalar( $v ) ? $v : '', $a );
	}

	public function import(): void {
		$this->guard( 'tseo_import_file' );
		$ok   = false;
		$file = isset( $_FILES['tseo_file']['tmp_name'] ) ? sanitize_text_field( $_FILES['tseo_file']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification
		if ( '' !== $file && is_uploaded_file( $file ) && filesize( $file ) < 1048576 ) {
			$j = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( is_array( $j ) && ( $j['format'] ?? '' ) === self::FORMAT && is_array( $j['settings'] ?? null ) ) {
				$new = self::clean( $j['settings'], Settings::defaults() );
				$cur = Settings::all();
				Settings::save( array_replace_recursive( $cur, $new, array( 'modules' => array_replace( $cur['modules'], (array) ( $new['modules'] ?? array() ) ) ) ) );
				update_option( 'total_seo_needs_flush', 1, true );
				do_action( 'tseo_purge_cache' );
				$ok = true;
			}
		}
		set_transient( $ok ? 'tseo_info_' . get_current_user_id() : 'tseo_error_' . get_current_user_id(), $ok ? __( 'Settings imported.', 'total-seo' ) : __( 'That file is not a Total SEO settings export.', 'total-seo' ), 60 );
		wp_safe_redirect( add_query_arg( array( 'page' => 'total-seo', 'tab' => 'import' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render(): void {
		echo '<h3>' . esc_html__( 'Export and import Total SEO settings', 'total-seo' ) . '</h3><p>' . esc_html__( 'Move your configuration to another site. Passwords and API keys are never exported. Redirects, snippets and per-page SEO data are not part of this file.', 'total-seo' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tseo_export' ), 'tseo_export' ) ) . '">' . esc_html__( 'Download settings', 'total-seo' ) . '</a></p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_import_file" />';
		wp_nonce_field( 'tseo_import_file' );
		echo '<input type="file" name="tseo_file" accept=".json,application/json" required /> <button class="button">' . esc_html__( 'Import settings', 'total-seo' ) . '</button></form>';
	}
}
