<?php
namespace TotalSEO\Modules\Htaccess;

defined( 'ABSPATH' ) || exit;

/**
 * Optional performance and security rules written to .htaccess, always inside
 * its own marked block, with a backup, and rolled back if the site breaks.
 * Every rule is wrapped in <IfModule> so a missing Apache module cannot cause a 500.
 */
final class Htaccess {

	public const MARKER = 'Total SEO';

	/** @return array<string,array{0:string,1:string}> key => [label, description] */
	public static function options(): array {
		return array(
			'gzip'    => array( __( 'Compression (gzip)', 'total-seo' ), __( 'Compresses HTML, CSS, JavaScript, JSON and SVG.', 'total-seo' ) ),
			'cache'   => array( __( 'Browser caching', 'total-seo' ), __( 'Long expiry for images, fonts, CSS and JavaScript. Your files must change name when updated (WordPress does this with version numbers).', 'total-seo' ) ),
			'headers' => array( __( 'Security headers', 'total-seo' ), __( 'Adds X-Content-Type-Options, Referrer-Policy and X-Frame-Options.', 'total-seo' ) ),
			'protect' => array( __( 'Protect sensitive files', 'total-seo' ), __( 'Denies web access to wp-config.php, readme.html, license.txt and .log, .sql and .bak files.', 'total-seo' ) ),
			'xmlrpc'  => array( __( 'Block xmlrpc.php', 'total-seo' ), __( 'Blocks the XML-RPC endpoint. Do not enable it if you use Jetpack or the WordPress mobile app.', 'total-seo' ) ),
			'images'  => array( __( 'Serve WebP/AVIF images', 'total-seo' ), __( 'Serves the converted copy of JPEG and PNG images to browsers that support it (needs the WebP / AVIF converter). If you use a CDN, make sure it varies its cache by the Accept header.', 'total-seo' ) ),
		);
	}

	public static function path(): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		return get_home_path() . '.htaccess';
	}

	public static function supported(): bool {
		global $is_apache; // True for Apache and LiteSpeed.
		return ! empty( $is_apache );
	}

	/** @param array<string,mixed> $enabled */
	public static function rules( array $enabled ): array {
		$r = array();
		if ( ! empty( $enabled['gzip'] ) ) {
			$r = array_merge(
				$r,
				array(
					'<IfModule mod_deflate.c>',
					'AddOutputFilterByType DEFLATE text/html text/plain text/css text/javascript application/javascript application/json application/xml image/svg+xml',
					'</IfModule>',
				)
			);
		}
		if ( ! empty( $enabled['cache'] ) ) {
			$r = array_merge(
				$r,
				array(
					'<IfModule mod_expires.c>',
					'ExpiresActive On',
					'ExpiresByType image/jpeg "access plus 1 year"',
					'ExpiresByType image/png "access plus 1 year"',
					'ExpiresByType image/gif "access plus 1 year"',
					'ExpiresByType image/webp "access plus 1 year"',
					'ExpiresByType image/avif "access plus 1 year"',
					'ExpiresByType image/svg+xml "access plus 1 year"',
					'ExpiresByType image/x-icon "access plus 1 year"',
					'ExpiresByType font/woff2 "access plus 1 year"',
					'ExpiresByType font/woff "access plus 1 year"',
					'ExpiresByType text/css "access plus 1 month"',
					'ExpiresByType text/javascript "access plus 1 month"',
					'ExpiresByType application/javascript "access plus 1 month"',
					'</IfModule>',
				)
			);
		}
		if ( ! empty( $enabled['headers'] ) ) {
			$r = array_merge(
				$r,
				array(
					'<IfModule mod_headers.c>',
					'Header always set X-Content-Type-Options "nosniff"',
					'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
					'Header always set X-Frame-Options "SAMEORIGIN"',
					'</IfModule>',
				)
			);
		}
		if ( ! empty( $enabled['protect'] ) ) {
			$r = array_merge(
				$r,
				array(
					'<IfModule mod_authz_core.c>',
					'<FilesMatch "^(wp-config\.php|readme\.html|license\.txt)$|\.(log|sql|bak)$">',
					'Require all denied',
					'</FilesMatch>',
					'</IfModule>',
				)
			);
		}
		if ( ! empty( $enabled['images'] ) && class_exists( '\\TotalSEO\\Modules\\Converter\\Converter' ) ) { // The converter belongs to the Speed add-on.
			$r = array_merge( $r, (array) \TotalSEO\Modules\Converter\Converter::apache_rules() );
		}
		if ( ! empty( $enabled['xmlrpc'] ) ) {
			$r = array_merge(
				$r,
				array(
					'<IfModule mod_authz_core.c>',
					'<Files xmlrpc.php>',
					'Require all denied',
					'</Files>',
					'</IfModule>',
				)
			);
		}
		return $r;
	}

	/** Lines currently inside our block. */
	public static function current(): array {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$path = self::path();
		return file_exists( $path ) ? extract_from_markers( $path, self::MARKER ) : array();
	}

	/** @param array<string,mixed> $enabled @return true|\WP_Error */
	public static function apply( array $enabled ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';

		if ( ! self::supported() ) {
			return new \WP_Error( 'tseo_ht_support', __( 'This server does not look like Apache or LiteSpeed, so .htaccess rules would have no effect.', 'total-seo' ) );
		}
		$path = self::path();
		$ok   = file_exists( $path ) ? wp_is_writable( $path ) : wp_is_writable( dirname( $path ) );
		if ( ! $ok ) {
			return new \WP_Error( 'tseo_ht_write', __( 'The .htaccess file is not writable.', 'total-seo' ) );
		}

		$existed = file_exists( $path );
		$backup  = self::backup( $path );
		if ( $existed && ! $backup ) {
			return new \WP_Error( 'tseo_ht_backup', __( 'Could not create a backup of .htaccess, so nothing was changed.', 'total-seo' ) );
		}
		if ( ! insert_with_markers( $path, self::MARKER, self::rules( $enabled ) ) ) {
			self::restore( $path, $backup, $existed );
			return new \WP_Error( 'tseo_ht_fail', __( 'Could not write the .htaccess file.', 'total-seo' ) );
		}
		if ( ! self::healthy() ) {
			self::restore( $path, $backup, $existed );
			return new \WP_Error( 'tseo_ht_broke', __( 'The site returned a server error after the change, so the previous .htaccess was restored.', 'total-seo' ) );
		}
		return true;
	}

	/** @return true|\WP_Error */
	public static function remove() {
		return self::apply( array() );
	}

	private static function backup( string $path ): ?string {
		if ( ! file_exists( $path ) ) {
			return null;
		}
		// Names start with ".ht": Apache denies web access to them by default.
		$copy = dirname( $path ) . '/.htaccess.tseo-backup-' . gmdate( 'YmdHis' );
		if ( ! copy( $path, $copy ) ) {
			return null;
		}
		$all = glob( dirname( $path ) . '/.htaccess.tseo-backup-*' ) ?: array();
		sort( $all );
		foreach ( array_slice( $all, 0, max( 0, count( $all ) - 3 ) ) as $old ) {
			wp_delete_file( $old );
		}
		return $copy;
	}

	private static function restore( string $path, ?string $backup, bool $existed ): void {
		if ( $backup && file_exists( $backup ) ) {
			copy( $backup, $path );
		} elseif ( ! $existed && file_exists( $path ) ) {
			wp_delete_file( $path ); // There was no file before.
		}
	}

	/** A server error on the home page means the rules broke something. Unknown (loopback blocked) is not an error. */
	private static function healthy(): bool {
		$res = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return true;
		}
		return (int) wp_remote_retrieve_response_code( $res ) < 500;
	}
}
