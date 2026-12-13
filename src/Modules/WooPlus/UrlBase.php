<?php
namespace TotalSEO\Modules\WooPlus;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shorter WooCommerce URLs: removes /product/, /product-category/, /product-tag/ and /brand/
 * (whatever the bases are called on your site). No rewrite rules are added or flushed:
 * links are shortened, and an incoming short address is resolved in the `request` filter.
 * Pages and posts always win over a product or term with the same address.
 * Old addresses keep working and redirect with a 301.
 */
final class UrlBase {

	/** setting => taxonomy */
	private const TAXES = array(
		'wp_strip_cat'   => 'product_cat',
		'wp_strip_tag'   => 'product_tag',
		'wp_strip_brand' => 'product_brand',
	);

	/** @var array<string,string> taxonomy => base slug being stripped */
	private array $tax = array();
	private string $product = '';

	public function register(): void {
		add_action( 'init', array( $this, 'setup' ), 99 );
	}

	public function setup(): void {
		$product = get_post_type_object( 'product' );
		if ( ! empty( Settings::get( 'wp_strip_product' ) ) && $product && is_array( $product->rewrite ) ) {
			$slug = trim( (string) $product->rewrite['slug'], '/' );
			if ( '' !== $slug && false === strpos( $slug, '%' ) ) { // A base with %product_cat% is not supported.
				$this->product = $slug;
			}
		}
		foreach ( self::TAXES as $setting => $tax ) {
			$obj = get_taxonomy( $tax );
			if ( ! empty( Settings::get( $setting ) ) && $obj && is_array( $obj->rewrite ) ) {
				$slug = trim( (string) $obj->rewrite['slug'], '/' );
				if ( '' !== $slug && false === strpos( $slug, '%' ) ) {
					$this->tax[ $tax ] = $slug;
				}
			}
		}
		if ( ! $this->product && ! $this->tax ) {
			return;
		}
		if ( $this->product ) {
			add_filter( 'post_type_link', array( $this, 'product_link' ), 20, 2 );
		}
		if ( $this->tax ) {
			add_filter( 'term_link', array( $this, 'term_link' ), 20, 3 );
		}
		if ( ! is_admin() ) {
			add_filter( 'request', array( $this, 'request' ), 20 );
			add_action( 'template_redirect', array( $this, 'old_to_new' ), 1 );
		}
	}

	/** Removes "/slug/" right after the site address. Public and pure so it can be tested. */
	public static function strip( string $link, string $home, string $slug ): string {
		$prefix = trailingslashit( $home ) . trim( $slug, '/' ) . '/';
		return 0 === strpos( $link, $prefix ) ? trailingslashit( $home ) . substr( $link, strlen( $prefix ) ) : $link;
	}

	public function product_link( $link, $post ) {
		return $post instanceof \WP_Post && 'product' === $post->post_type && is_string( $link ) ? self::strip( $link, home_url( '/' ), $this->product ) : $link;
	}

	public function term_link( $link, $term, $taxonomy ) {
		return isset( $this->tax[ $taxonomy ] ) && is_string( $link ) ? self::strip( $link, home_url( '/' ), $this->tax[ $taxonomy ] ) : $link;
	}

	/** Turns a request that WordPress read as a page or post into the product or term it really is. */
	public function request( $qv ) {
		if ( ! is_array( $qv ) ) {
			return $qv;
		}
		$path = isset( $qv['pagename'] ) ? (string) $qv['pagename'] : ( isset( $qv['name'] ) && ! isset( $qv['post_type'] ) ? (string) $qv['name'] : '' );
		if ( '' === $path || isset( $qv['feed'] ) || isset( $qv['embed'] ) || isset( $qv['preview'] ) ) {
			return $qv;
		}
		$paged = 0;
		if ( preg_match( '#^(.+)/page/(\d+)$#', $path, $m ) ) {
			$path  = $m[1];
			$paged = (int) $m[2];
		}
		$path = trim( $path, '/' );
		if ( get_page_by_path( $path ) ) { // A page of that address always wins.
			return $qv;
		}
		global $wpdb;
		$last = basename( $path );
		if ( false === strpos( $path, '/' ) ) {
			$types = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_type FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' AND post_type IN ('post','product')", $last ) ); // phpcs:ignore WordPress.DB
			if ( in_array( 'post', $types, true ) ) {
				return $qv;
			}
			if ( $this->product && in_array( 'product', $types, true ) ) {
				return array( 'post_type' => 'product', 'product' => $last, 'name' => $last ) + array_diff_key( $qv, array_flip( array( 'pagename', 'name' ) ) );
			}
		}
		foreach ( $this->tax as $tax => $_base ) {
			$term = get_term_by( 'slug', $last, $tax );
			if ( ! $term instanceof \WP_Term || ! $this->path_matches( $term, $path ) ) {
				continue;
			}
			$out = array_diff_key( $qv, array_flip( array( 'pagename', 'name' ) ) );
			$tx  = get_taxonomy( $tax );
			$out[ $tx && $tx->query_var ? $tx->query_var : $tax ] = $term->slug;
			if ( $paged > 1 ) {
				$out['paged'] = $paged;
			}
			return $out;
		}
		return $qv;
	}

	/** The address must be the term's own path: parent/child must really be parent and child. */
	private function path_matches( \WP_Term $term, string $path ): bool {
		$parts = array();
		$cur   = $term;
		while ( $cur instanceof \WP_Term ) {
			array_unshift( $parts, $cur->slug );
			$cur = $cur->parent ? get_term( (int) $cur->parent, $cur->taxonomy ) : null;
		}
		return implode( '/', $parts ) === $path || ! is_taxonomy_hierarchical( $term->taxonomy ) && $term->slug === $path;
	}

	/** Old address (with the base) answers with a 301 to the short one. */
	public function old_to_new(): void {
		$target = '';
		$bases  = array();
		if ( $this->product && is_singular( 'product' ) ) {
			$target = (string) get_permalink();
			$bases  = array( $this->product );
		} elseif ( $this->tax && ( is_tax() || is_category() || is_tag() ) ) {
			$obj = get_queried_object();
			if ( $obj instanceof \WP_Term && isset( $this->tax[ $obj->taxonomy ] ) ) {
				$link   = get_term_link( $obj );
				$target = is_wp_error( $link ) ? '' : $link;
				$bases  = array( $this->tax[ $obj->taxonomy ] );
				$paged  = (int) get_query_var( 'paged' );
				if ( '' !== $target && $paged > 1 ) {
					$target = trailingslashit( $target ) . 'page/' . $paged . '/';
				}
			}
		}
		if ( '' === $target ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security
		$req  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$rel  = ltrim( substr( $req, strlen( rtrim( $home, '/' ) ) ), '/' );
		foreach ( $bases as $b ) {
			if ( 0 === strpos( $rel, $b . '/' ) ) {
				$q = (string) wp_parse_url( $uri, PHP_URL_QUERY );
				wp_safe_redirect( $target . ( '' !== $q ? '?' . $q : '' ), 301 );
				exit;
			}
		}
	}
}
