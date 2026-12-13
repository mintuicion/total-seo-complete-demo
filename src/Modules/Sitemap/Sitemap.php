<?php
namespace TotalSEO\Modules\Sitemap;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Virtual XML sitemap. Output is cached; any content change bumps a version
 * number so the cache regenerates on the next request (no file writes).
 */
final class Sitemap {

	private const VERSION_OPTION = 'total_seo_sitemap_ver';
	private static bool $bumped  = false;

	public function register(): void {
		add_action( 'init', array( $this, 'add_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		add_filter( 'redirect_canonical', array( $this, 'no_canonical_redirect' ) );
		add_action( 'template_redirect', array( $this, 'render' ), 0 );

		add_action( 'transition_post_status', array( __CLASS__, 'invalidate' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate' ) );
		add_action( 'created_term', array( __CLASS__, 'invalidate' ) );
		add_action( 'edited_term', array( __CLASS__, 'invalidate' ) );
		add_action( 'delete_term', array( __CLASS__, 'invalidate' ) );
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 10, 3 );
	}

	public function add_rules(): void {
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?tseo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap-(.+)-(\d+)\.xml$', 'index.php?tseo_sitemap=$matches[1]&tseo_page=$matches[2]', 'top' );
	}

	public function query_vars( array $vars ): array {
		$vars[] = 'tseo_sitemap';
		$vars[] = 'tseo_page';
		return $vars;
	}

	public function no_canonical_redirect( $redirect ) {
		return get_query_var( 'tseo_sitemap' ) ? false : $redirect;
	}

	public function on_meta( $meta_id, $post_id, $key ): void {
		if ( '_tseo_noindex' === $key ) {
			self::invalidate();
		}
	}

	/** Bump the cache version once per request. */
	public static function invalidate(): void {
		if ( self::$bumped ) {
			return;
		}
		self::$bumped = true;
		update_option( self::VERSION_OPTION, (int) get_option( self::VERSION_OPTION, 1 ) + 1, true );
	}

	private function per_page(): int {
		return max( 100, min( 2000, (int) Settings::get( 'sitemap_per_page', 1000 ) ) );
	}

	/** @return string[] */
	private function post_types(): array {
		$configured = (array) Settings::get( 'sitemap_post_types' );
		$public     = array_keys( get_post_types( array( 'public' => true ) ) );
		$types      = $configured ? array_intersect( $configured, $public ) : $public;
		$types      = array_diff( $types, array( 'attachment' ), (array) Settings::get( 'noindex_post_types' ) );
		return array_values( $types );
	}

	/** @return string[] */
	private function taxonomies(): array {
		$public = array_keys( get_taxonomies( array( 'public' => true ) ) );
		$types  = array_intersect( (array) Settings::get( 'sitemap_taxonomies' ), $public );
		return array_values( array_diff( $types, (array) Settings::get( 'noindex_taxonomies' ) ) );
	}

	private function post_query_args( string $type ): array {
		return array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'has_password'           => false,
			'ignore_sticky_posts'    => true,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'post__not_in'           => array_map( 'intval', (array) apply_filters( 'tseo_sitemap_excluded_ids', array(), $type ) ),
			'meta_query'             => array(
				'relation' => 'OR',
				array( 'key' => '_tseo_noindex', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_tseo_noindex', 'value' => '1', 'compare' => '!=' ),
			),
		);
	}

	public function render(): void {
		$what = get_query_var( 'tseo_sitemap' );
		if ( ! $what ) {
			return;
		}
		$page = max( 1, (int) get_query_var( 'tseo_page' ) );
		$key  = 'tseo_sm_' . md5( (int) get_option( self::VERSION_OPTION, 1 ) . '|' . $what . '|' . $page );
		$xml  = get_transient( $key );

		if ( false === $xml ) {
			$xml = 'index' === $what ? $this->build_index() : $this->build_sitemap( (string) $what, $page );
			if ( null !== $xml ) {
				set_transient( $key, $xml, 12 * HOUR_IN_SECONDS );
			}
		}

		if ( null === $xml || false === $xml ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_xml().
		exit;
	}

	private function url( string $loc, string $lastmod = '' ): string {
		$out = '<url><loc>' . esc_xml( esc_url_raw( $loc ) ) . '</loc>';
		if ( '' !== $lastmod && '0000-00-00 00:00:00' !== $lastmod ) {
			$out .= '<lastmod>' . esc_xml( mysql2date( 'c', $lastmod, false ) ) . '</lastmod>';
		}
		return $out . '</url>';
	}

	private function wrap( string $root, string $body ): string {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<' . $root . ' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
			. $body . "\n</{$root}>\n";
	}

	private function build_index(): string {
		$per  = $this->per_page();
		$body = '';

		foreach ( $this->post_types() as $type ) {
			$q = new \WP_Query( array_merge( $this->post_query_args( $type ), array( 'posts_per_page' => 1, 'fields' => 'ids' ) ) );
			if ( ! $q->found_posts ) {
				continue;
			}
			$last  = get_post_field( 'post_modified_gmt', $q->posts[0] );
			$pages = (int) ceil( $q->found_posts / $per );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$body .= '<sitemap><loc>' . esc_xml( esc_url_raw( home_url( "/sitemap-{$type}-{$i}.xml" ) ) ) . '</loc>'
					. ( $last ? '<lastmod>' . esc_xml( mysql2date( 'c', $last, false ) ) . '</lastmod>' : '' ) . '</sitemap>';
			}
		}

		foreach ( $this->taxonomies() as $tax ) {
			$count = (int) wp_count_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) );
			for ( $i = 1, $pages = (int) ceil( $count / $per ); $i <= $pages; $i++ ) {
				$body .= '<sitemap><loc>' . esc_xml( esc_url_raw( home_url( "/sitemap-tax-{$tax}-{$i}.xml" ) ) ) . '</loc></sitemap>';
			}
		}
		return $this->wrap( 'sitemapindex', $body );
	}

	private function build_sitemap( string $what, int $page ): ?string {
		$per  = $this->per_page();
		$body = '';

		if ( str_starts_with( $what, 'tax-' ) ) {
			$tax = substr( $what, 4 );
			if ( ! in_array( $tax, $this->taxonomies(), true ) ) {
				return null;
			}
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true, 'number' => $per, 'offset' => ( $page - 1 ) * $per, 'orderby' => 'id' ) );
			if ( is_wp_error( $terms ) || ! $terms ) {
				return null;
			}
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$body .= $this->url( $link );
				}
			}
			return $this->wrap( 'urlset', $body );
		}

		$types = $this->post_types();
		if ( ! in_array( $what, $types, true ) ) {
			return null;
		}
		$q = new \WP_Query( array_merge( $this->post_query_args( $what ), array( 'posts_per_page' => $per, 'paged' => $page, 'no_found_rows' => true ) ) );
		if ( ! $q->posts ) {
			return null;
		}
		if ( 1 === $page && $what === $types[0] && 'posts' === get_option( 'show_on_front' ) ) {
			$body .= $this->url( home_url( '/' ) );
		}
		foreach ( $q->posts as $post ) {
			$body .= $this->url( get_permalink( $post ), $post->post_modified_gmt );
		}
		return $this->wrap( 'urlset', $body );
	}
}
