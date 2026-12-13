<?php
namespace TotalSEO\Modules\Meta;

use TotalSEO\Settings;
use TotalSEO\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output: <title>, description, canonical, robots, Open Graph, Twitter.
 */
final class Meta {

	public function register(): void {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( $this, 'title' ), 20 );
		add_filter( 'document_title_separator', array( $this, 'separator' ) );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( $this, 'output' ), 1 );
	}

	public function separator(): string {
		return (string) Settings::get( 'separator', '-' );
	}

	private function post(): ?\WP_Post {
		if ( is_singular() ) {
			$post = get_queried_object();
			return $post instanceof \WP_Post ? $post : null;
		}
		return null;
	}

	public function title( string $title ): string {
		$post = $this->post();
		if ( $post ) {
			return Templates::post_title( $post );
		}
		if ( is_front_page() || is_home() ) {
			return Templates::replace( (string) Settings::get( 'title_home' ) );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$custom = trim( (string) get_term_meta( $term->term_id, '_tseo_title', true ) );
				return Templates::replace( '' !== $custom ? $custom : (string) Settings::get( 'title_archive' ), array( 'term' => $term->name ) );
			}
		}
		return $title; // Search, 404, author, dates: core default.
	}

	public function description(): string {
		$post = $this->post();
		if ( $post ) {
			return Templates::post_description( $post );
		}
		if ( is_front_page() || is_home() ) {
			return Templates::plain( get_bloginfo( 'description' ) );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$custom = $term instanceof \WP_Term ? trim( (string) get_term_meta( $term->term_id, '_tseo_desc', true ) ) : '';
			if ( '' !== $custom ) {
				return Templates::truncate( Templates::plain( $custom ) );
			}
			if ( $term instanceof \WP_Term && '' !== $term->description ) {
				return Templates::truncate( Templates::plain( $term->description ) );
			}
		}
		return '';
	}

	public function canonical(): string {
		$post = $this->post();
		if ( $post ) {
			$custom = (string) get_post_meta( $post->ID, '_tseo_canonical', true );
			if ( '' !== $custom ) {
				return esc_url_raw( $custom );
			}
			return (string) wp_get_canonical_url( $post );
		}
		if ( is_front_page() ) {
			return home_url( '/' );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					$paged = (int) get_query_var( 'paged' );
					return $paged > 1 ? get_pagenum_link( $paged ) : $link;
				}
			}
		}
		return '';
	}

	/** @param array<string,mixed> $robots */
	public function robots( array $robots ): array {
		$noindex  = false;
		$nofollow = false;
		$post     = $this->post();

		if ( $post ) {
			$meta = (string) get_post_meta( $post->ID, '_tseo_noindex', true );
			if ( '1' === $meta ) {
				$noindex = true;
			} elseif ( '0' !== $meta ) {
				$noindex = in_array( $post->post_type, (array) Settings::get( 'noindex_post_types' ), true );
			}
			$nofollow = '1' === (string) get_post_meta( $post->ID, '_tseo_nofollow', true );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term    = get_queried_object();
			$noindex = $term instanceof \WP_Term && in_array( $term->taxonomy, (array) Settings::get( 'noindex_taxonomies' ), true );
			$own     = $term instanceof \WP_Term ? (string) get_term_meta( $term->term_id, '_tseo_noindex', true ) : '';
			if ( '' !== $own ) {
				$noindex = '1' === $own;
			}
		} elseif ( is_author() ) {
			$noindex = (bool) Settings::get( 'noindex_author' );
		} elseif ( is_date() ) {
			$noindex = (bool) Settings::get( 'noindex_date' );
		} elseif ( is_search() ) {
			$noindex = (bool) Settings::get( 'noindex_search' );
		}

		if ( $noindex ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'] );
		}
		if ( $nofollow ) {
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	private function image( ?\WP_Post $post ): array {
		$url = '';
		$w   = 0;
		$h   = 0;
		if ( $post ) {
			$url = (string) get_post_meta( $post->ID, '_tseo_og_image', true );
			if ( '' === $url && has_post_thumbnail( $post ) ) {
				$src = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $post ), 'full' );
				if ( $src ) {
					list( $url, $w, $h ) = $src;
				}
			}
		}
		if ( '' === $url ) {
			$url = (string) Settings::get( 'default_og_image' );
		}
		return array( $url, $w, $h );
	}

	public function output(): void {
		$post  = $this->post();
		$desc  = $this->description();
		$canon = $this->canonical();
		$title = $post ? Templates::post_title( $post ) : wp_get_document_title();

		echo "\n<!-- Total SEO " . esc_html( TSEO_VERSION ) . " -->\n";

		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
		if ( '' !== $canon ) {
			echo '<link rel="canonical" href="' . esc_url( $canon ) . '" />' . "\n";
		}

		if ( Settings::get( 'og_enabled' ) ) {
			$og_title = $post ? (string) get_post_meta( $post->ID, '_tseo_og_title', true ) : '';
			$og_desc  = $post ? (string) get_post_meta( $post->ID, '_tseo_og_desc', true ) : '';
			$og_title = '' !== $og_title ? $og_title : $title;
			$og_desc  = '' !== $og_desc ? $og_desc : $desc;
			list( $img, $w, $h ) = $this->image( $post );

			$tags = array(
				'og:locale'    => get_locale(),
				'og:type'      => (string) apply_filters( 'tseo_og_type', $post && 'post' === $post->post_type ? 'article' : 'website', $post ),
				'og:title'     => $og_title,
				'og:description' => $og_desc,
				'og:url'       => $canon,
				'og:site_name' => get_bloginfo( 'name' ),
			);
			foreach ( $tags as $prop => $value ) {
				if ( '' !== (string) $value ) {
					$content = 'og:url' === $prop ? esc_url( $value ) : esc_attr( $value );
					echo '<meta property="' . esc_attr( $prop ) . '" content="' . $content . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
				}
			}
			if ( '' !== $img ) {
				echo '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
				if ( $w && $h ) {
					echo '<meta property="og:image:width" content="' . (int) $w . '" />' . "\n";
					echo '<meta property="og:image:height" content="' . (int) $h . '" />' . "\n";
				}
			}
			if ( $post && 'post' === $post->post_type ) {
				echo '<meta property="article:published_time" content="' . esc_attr( get_the_date( 'c', $post ) ) . '" />' . "\n";
				echo '<meta property="article:modified_time" content="' . esc_attr( get_the_modified_date( 'c', $post ) ) . '" />' . "\n";
			}

			$card = (string) Settings::get( 'twitter_card' );
			if ( '' !== $card ) {
				echo '<meta name="twitter:card" content="' . esc_attr( '' !== $img ? $card : 'summary' ) . '" />' . "\n";
				echo '<meta name="twitter:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
				if ( '' !== $og_desc ) {
					echo '<meta name="twitter:description" content="' . esc_attr( $og_desc ) . '" />' . "\n";
				}
				if ( '' !== $img ) {
					echo '<meta name="twitter:image" content="' . esc_url( $img ) . '" />' . "\n";
				}
				$site = (string) Settings::get( 'twitter_site' );
				if ( '' !== $site ) {
					echo '<meta name="twitter:site" content="@' . esc_attr( ltrim( $site, '@' ) ) . '" />' . "\n";
				}
			}
		}
		echo "<!-- /Total SEO -->\n";
	}
}
