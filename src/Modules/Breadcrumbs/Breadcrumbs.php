<?php
namespace TotalSEO\Modules\Breadcrumbs;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Visible breadcrumbs: [tseo_breadcrumbs] shortcode and tseo_breadcrumbs() template function.
 * The BreadcrumbList structured data is handled by the Schema module, so no markup duplicates it here.
 */
final class Breadcrumbs {

	public function register(): void {
		add_shortcode( 'tseo_breadcrumbs', array( $this, 'shortcode' ) );
		require_once __DIR__ . '/functions.php';
	}

	public function shortcode(): string {
		return self::render();
	}

	/** @return array<int,array{0:string,1:string}> label, url ('' for the current page) */
	public static function trail(): array {
		$trail = array( array( __( 'Home', 'total-seo' ), home_url( '/' ) ) );
		if ( is_front_page() ) {
			return array( array( __( 'Home', 'total-seo' ), '' ) );
		}
		if ( is_home() ) {
			$trail[] = array( wp_strip_all_tags( get_the_title( (int) get_option( 'page_for_posts' ) ) ), '' );
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			$type = get_post_type_object( $post->post_type );
			if ( is_post_type_hierarchical( $post->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $a ) {
					$trail[] = array( wp_strip_all_tags( get_the_title( $a ) ), (string) get_permalink( $a ) );
				}
			} else {
				if ( $type && $type->has_archive && 'post' !== $post->post_type ) {
					$trail[] = array( $type->labels->name, (string) get_post_type_archive_link( $post->post_type ) );
				}
				foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
					if ( ! $tax->public || ! $tax->hierarchical ) {
						continue;
					}
					$terms = get_the_terms( $post, $tax->name );
					if ( $terms && ! is_wp_error( $terms ) ) {
						$term = reset( $terms );
						foreach ( array_reverse( get_ancestors( $term->term_id, $tax->name, 'taxonomy' ) ) as $aid ) {
							$anc = get_term( $aid, $tax->name );
							if ( $anc instanceof \WP_Term ) {
								$trail[] = array( $anc->name, (string) get_term_link( $anc ) );
							}
						}
						$trail[] = array( $term->name, (string) get_term_link( $term ) );
						break;
					}
				}
			}
			$trail[] = array( wp_strip_all_tags( get_the_title( $post ) ), '' );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $aid ) {
				$anc = get_term( $aid, $term->taxonomy );
				if ( $anc instanceof \WP_Term ) {
					$trail[] = array( $anc->name, (string) get_term_link( $anc ) );
				}
			}
			$trail[] = array( $term->name, '' );
		} elseif ( is_post_type_archive() ) {
			$trail[] = array( post_type_archive_title( '', false ), '' );
		} elseif ( is_author() ) {
			$trail[] = array( get_the_author_meta( 'display_name', (int) get_queried_object_id() ), '' );
		} elseif ( is_search() ) {
			/* translators: %s: search words */
			$trail[] = array( sprintf( __( 'Search: %s', 'total-seo' ), get_search_query() ), '' );
		} elseif ( is_404() ) {
			$trail[] = array( __( 'Page not found', 'total-seo' ), '' );
		} elseif ( is_date() ) {
			$trail[] = array( wp_strip_all_tags( get_the_archive_title() ), '' );
		}
		return $trail;
	}

	public static function render(): string {
		$trail = self::trail();
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$sep  = (string) Settings::get( 'breadcrumbs_sep' );
		$html = '<nav class="tseo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'total-seo' ) . '"><ol style="list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.4em">';
		$last = count( $trail ) - 1;
		foreach ( $trail as $i => $c ) {
			$html .= '<li>';
			$html .= ( '' !== $c[1] && $i !== $last ) ? '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>' : '<span aria-current="page">' . esc_html( $c[0] ) . '</span>';
			if ( $i !== $last ) {
				$html .= ' <span aria-hidden="true">' . esc_html( $sep ) . '</span>';
			}
			$html .= '</li>';
		}
		return $html . '</ol></nav>';
	}
}
