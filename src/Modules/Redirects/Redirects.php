<?php
namespace TotalSEO\Modules\Redirects;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects (301/302/307/308/410) and 404 log.
 *
 * Exact matches use one indexed lookup by hash, and no query at all while
 * there are no redirects. Regex rules live in a small cached option.
 */
final class Redirects {

	public const COUNT_OPTION = 'total_seo_redirect_count';
	public const RULES_OPTION = 'total_seo_regex_rules';
	public const MAP_OPTION   = 'total_seo_redirect_map';
	private const MAP_LIMIT  = 300;
	public const TYPES        = array( 301, 302, 307, 308, 410 );

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle' ), 1 );
		add_action( 'post_updated', array( $this, 'on_slug_change' ), 10, 3 );
	}

	/* ---------------------------------------------------------------- Matching */

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tseo_redirects';
	}

	public static function log_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tseo_404';
	}

	/** Path (+ optional query) of an input that may be a full URL. */
	public static function path_of( string $input ): string {
		$input = trim( $input );
		$parts = wp_parse_url( $input );
		$path  = $parts['path'] ?? $input;
		$base  = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( '' !== $base && '/' !== $base && str_starts_with( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	public static function normalize( string $path ): string {
		$path = rawurldecode( self::path_of( $path ) );
		$path = '/' . trim( $path, '/' );
		return mb_strtolower( $path );
	}

	public function handle(): void {
		global $wpdb;

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = self::path_of( (string) strtok( $uri, '?' ) );

		if ( (int) get_option( self::COUNT_OPTION, 0 ) > 0 ) {
			$norm = self::normalize( $path );
			$map  = get_option( self::MAP_OPTION, false ); // Autoloaded: with up to MAP_LIMIT plain rules a page view needs no query at all.
			if ( is_array( $map ) ) {
				$hit = $map[ md5( $norm ) ] ?? null;
				$row = $hit ? (object) array( 'id' => $hit[0], 'target' => $hit[1], 'type' => $hit[2] ) : null;
			} else {
				$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( 'SELECT id, target, type FROM ' . self::table() . ' WHERE source_hash = %s AND is_regex = 0 AND active = 1 LIMIT 1', md5( $norm ) ) // phpcs:ignore WordPress.DB.PreparedSQL
				);
			}
			if ( $row ) {
				$this->go( (int) $row->id, (string) $row->target, (int) $row->type, $norm );
			}

			$rules = get_option( self::RULES_OPTION, array() );
			if ( is_array( $rules ) ) {
				foreach ( $rules as $rule ) {
					$pattern = '~' . str_replace( '~', '\~', $rule['source'] ) . '~i';
					if ( 1 === @preg_match( $pattern, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
						$target = (string) preg_replace( $pattern, $rule['target'], $path );
						$this->go( (int) $rule['id'], $target, (int) $rule['type'], $norm );
					}
				}
			}
		}

		if ( is_404() && Settings::get( 'log_404' ) ) {
			$this->log_404( $path );
		}
	}

	private function go( int $id, string $target, int $type, string $current_norm ): void {
		global $wpdb;

		if ( 410 === $type ) {
			$this->hit( $id );
			global $wp_query;
			$wp_query->set_404();
			status_header( 410 );
			nocache_headers();
			return;
		}

		$url = str_starts_with( $target, '/' ) ? home_url( $target ) : $target;
		if ( self::normalize( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === $current_norm
			&& wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return; // Would loop.
		}
		$this->hit( $id );
		// Admin-defined target, external URLs are allowed on purpose.
		wp_redirect( $url, in_array( $type, self::TYPES, true ) ? $type : 301, 'Total SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	private function hit( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET hits = hits + 1, last_hit = %s WHERE id = %d', current_time( 'mysql', true ), $id ) ); // phpcs:ignore
	}

	private function log_404( string $path ): void {
		global $wpdb;
		if ( preg_match( '~/(favicon\.ico|apple-touch-icon[^/]*|wp-content/.*)$~i', $path ) ) {
			return;
		}
		$url = mb_substr( $path, 0, 2000 );
		$ref = wp_get_raw_referer();
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare(
				'INSERT INTO ' . self::log_table() . ' (url_hash, url, referrer, hits, last_hit) VALUES (%s, %s, %s, 1, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_hit = VALUES(last_hit), referrer = VALUES(referrer)',
				md5( self::normalize( $url ) ),
				$url,
				$ref ? mb_substr( $ref, 0, 2000 ) : '',
				current_time( 'mysql', true )
			)
		);
		if ( 1 === wp_rand( 1, 200 ) ) { // Cheap housekeeping: keep 90 days.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::log_table() . ' WHERE last_hit < %s', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		}
	}

	/* ------------------------------------------------------- Automatic on slug */

	public function on_slug_change( int $post_id, \WP_Post $after, \WP_Post $before ): void {
		if ( ! Settings::get( 'redirect_on_slug' ) ) {
			return;
		}
		if ( 'publish' !== $after->post_status || 'publish' !== $before->post_status ) {
			return;
		}
		if ( $after->post_name === $before->post_name && $after->post_parent === $before->post_parent ) {
			return;
		}
		if ( ! is_post_type_viewable( $after->post_type ) ) {
			return;
		}
		$old = get_permalink( $before );
		$new = get_permalink( $after );
		if ( ! $old || ! $new || self::normalize( $old ) === self::normalize( $new ) ) {
			return;
		}
		self::add( $old, $new, 301 );
	}

	/* --------------------------------------------------------------- Admin API */

	/** @return int|\WP_Error New row id. */
	public static function add( string $source, string $target, int $type = 301, bool $regex = false ) {
		global $wpdb;

		$source = trim( $source );
		$target = trim( $target );
		if ( '' === $source ) {
			return new \WP_Error( 'tseo_source', __( 'The source URL is required.', 'total-seo' ) );
		}
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$type = 301;
		}
		if ( 410 !== $type ) {
			$target = str_starts_with( $target, '/' ) ? '/' . ltrim( $target, '/' ) : esc_url_raw( $target );
			if ( '' === $target ) {
				return new \WP_Error( 'tseo_target', __( 'The target URL is required.', 'total-seo' ) );
			}
		} else {
			$target = '';
		}

		if ( $regex ) {
			if ( false === @preg_match( '~' . str_replace( '~', '\~', $source ) . '~i', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return new \WP_Error( 'tseo_regex', __( 'The regular expression is not valid.', 'total-seo' ) );
			}
			$hash = md5( $source );
		} else {
			$source = self::path_of( $source );
			$hash   = md5( self::normalize( $source ) );
			if ( $target && self::normalize( $target ) === self::normalize( $source ) ) {
				return new \WP_Error( 'tseo_loop', __( 'Source and target are the same.', 'total-seo' ) );
			}
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE source_hash = %s AND is_regex = 0 LIMIT 1', $hash ) ); // phpcs:ignore
			if ( $exists ) {
				return new \WP_Error( 'tseo_exists', __( 'A redirect for that URL already exists.', 'total-seo' ) );
			}
		}

		$wpdb->insert( // phpcs:ignore
			self::table(),
			array(
				'source'      => $source,
				'source_hash' => $hash,
				'target'      => $target,
				'type'        => $type,
				'is_regex'    => $regex ? 1 : 0,
				'active'      => 1,
				'created'     => current_time( 'mysql', true ),
			)
		);
		$id = (int) $wpdb->insert_id;
		self::refresh_cache();
		return $id;
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore
		self::refresh_cache();
	}

	public static function toggle( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET active = 1 - active WHERE id = %d', $id ) ); // phpcs:ignore
		self::refresh_cache();
	}

	/** @return array{rows: array, total: int} */
	public static function list( int $paged = 1, string $search = '', int $per_page = 20 ): array {
		global $wpdb;
		$where = '1=1';
		$args  = array();
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = '(source LIKE %s OR target LIKE %s)';
			$args  = array( $like, $like );
		}
		$total = (int) ( $args
			? $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE $where", $args ) ) // phpcs:ignore
			: $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ) ); // phpcs:ignore
		$args[] = $per_page;
		$args[] = max( 0, ( $paged - 1 ) * $per_page );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", $args ) ); // phpcs:ignore
		return array( 'rows' => $rows ?: array(), 'total' => $total );
	}

	public static function list_404( int $paged = 1, int $per_page = 25 ): array {
		global $wpdb;
		$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::log_table() ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::log_table() . ' ORDER BY hits DESC, last_hit DESC LIMIT %d OFFSET %d', $per_page, max( 0, ( $paged - 1 ) * $per_page ) ) ); // phpcs:ignore
		return array( 'rows' => $rows ?: array(), 'total' => $total );
	}

	public static function delete_404( int $id = 0 ): void {
		global $wpdb;
		if ( $id ) {
			$wpdb->delete( self::log_table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore
		} else {
			$wpdb->query( 'TRUNCATE TABLE ' . self::log_table() ); // phpcs:ignore
		}
	}

	/** Recount active rules and rebuild the cached regex list. */
	public static function refresh_cache(): void {
		global $wpdb;
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE active = 1' ); // phpcs:ignore
		update_option( self::COUNT_OPTION, $count, true );
		$plain = $count ? $wpdb->get_results( 'SELECT id, source_hash, target, type FROM ' . self::table() . ' WHERE is_regex = 0 AND active = 1 ORDER BY id DESC LIMIT ' . ( self::MAP_LIMIT + 1 ), ARRAY_A ) : array(); // phpcs:ignore
		if ( count( $plain ) > self::MAP_LIMIT ) {
			delete_option( self::MAP_OPTION ); // Too many for memory on every page: look them up with an indexed query instead.
		} else {
			$map = array();
			foreach ( array_reverse( $plain ) as $r ) { // Oldest first, so the first rule wins like the query did.
				if ( ! isset( $map[ $r['source_hash'] ] ) ) {
					$map[ $r['source_hash'] ] = array( (int) $r['id'], (string) $r['target'], (int) $r['type'] );
				}
			}
			update_option( self::MAP_OPTION, $map, true );
		}
		$regex = $wpdb->get_results( 'SELECT id, source, target, type FROM ' . self::table() . ' WHERE is_regex = 1 AND active = 1 ORDER BY id', ARRAY_A ); // phpcs:ignore
		update_option( self::RULES_OPTION, $regex ?: array(), true );
	}
}
