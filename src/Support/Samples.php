<?php
namespace TotalSEO\Support;

defined( 'ABSPATH' ) || exit;

/**
 * One address per kind of page (home, posts page, newest post of each type, busiest term of each taxonomy, search).
 * Used to build per-template files (Speed add-on) and to scan what a page sets (Cookies add-on).
 */
final class Samples {

	/** Keyed by template; empty values are dropped. */
	public static function urls(): array {
		$out         = array( 'front' => home_url( '/' ) );
		$blog        = (int) get_option( 'page_for_posts' );
		$out['blog'] = $blog ? (string) get_permalink( $blog ) : '';
		$types       = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		foreach ( $types as $type ) {
			$p = get_posts( array( 'post_type' => $type, 'numberposts' => 1, 'post_status' => 'publish', 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids' ) );
			if ( $p ) {
				$out[ 'single-' . $type ] = (string) get_permalink( $p[0] );
			}
		}
		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'number' => 1, 'orderby' => 'count', 'order' => 'DESC', 'hide_empty' => true ) );
			if ( $terms && ! is_wp_error( $terms ) ) {
				$link = get_term_link( $terms[0] );
				if ( ! is_wp_error( $link ) ) {
					$out[ 'tax-' . $tax ] = (string) $link;
				}
			}
		}
		$out['search'] = home_url( '/?s=a' );
		return array_filter( $out );
	}
}
