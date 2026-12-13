<?php
namespace TotalSEO\Modules\Llms;

use TotalSEO\Modules\Sitemap\Sitemap;
use TotalSEO\Settings;
use TotalSEO\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Virtual /llms.txt (llms.txt proposal): a Markdown index of the site for AI assistants.
 * Cached and rebuilt automatically when content changes.
 */
final class Llms {

	public function register(): void {
		add_action( 'init', array( $this, 'add_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'redirect_canonical', array( $this, 'no_canonical_redirect' ) );
		add_action( 'template_redirect', array( $this, 'render' ), 0 );

		add_action( 'transition_post_status', array( Sitemap::class, 'invalidate' ) );
		add_action( 'deleted_post', array( Sitemap::class, 'invalidate' ) );
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'update_option_blogname', array( Sitemap::class, 'invalidate' ) );
		add_action( 'update_option_blogdescription', array( Sitemap::class, 'invalidate' ) );
	}

	public function add_rules(): void {
		add_rewrite_rule( '^llms\.txt$', 'index.php?tseo_llms=1', 'top' );
	}

	public function query_vars( array $vars ): array {
		$vars[] = 'tseo_llms';
		return $vars;
	}

	public function no_canonical_redirect( $redirect ) {
		return get_query_var( 'tseo_llms' ) ? false : $redirect;
	}

	public function on_meta( $meta_id, $post_id, $key ): void {
		if ( in_array( $key, array( '_tseo_llms', '_tseo_desc', '_tseo_noindex' ), true ) ) {
			Sitemap::invalidate();
		}
	}

	public function render(): void {
		if ( ! get_query_var( 'tseo_llms' ) ) {
			return;
		}
		$key  = 'tseo_llms_' . md5( (string) get_option( 'total_seo_sitemap_ver', 1 ) . '|' . wp_json_encode( Settings::all() ) );
		$body = get_transient( $key );
		if ( false === $body ) {
			$body = self::build();
			set_transient( $key, $body, 12 * HOUR_IN_SECONDS );
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text, not HTML.
		exit;
	}

	/** @return string[] */
	private static function post_types(): array {
		$public     = array_keys( get_post_types( array( 'public' => true ) ) );
		$configured = (array) Settings::get( 'llms_post_types' );
		$types      = $configured ? array_intersect( $configured, $public ) : array_intersect( array( 'page', 'post', 'product' ), $public );
		return array_values( array_diff( $types, array( 'attachment' ), (array) Settings::get( 'noindex_post_types' ) ) );
	}

	private static function line( \WP_Post $post ): string {
		$title = str_replace( array( '[', ']' ), array( '(', ')' ), Templates::plain( get_the_title( $post ) ) );
		$desc  = trim( (string) get_post_meta( $post->ID, Templates::META_DESC, true ) );
		$desc  = '' !== $desc ? Templates::replace( $desc, Templates::post_context( $post ) ) : Templates::auto_excerpt( $post );
		$desc  = Templates::truncate( $desc, 150 );
		return '- [' . $title . '](' . esc_url_raw( get_permalink( $post ) ) . ')' . ( '' !== $desc ? ': ' . $desc : '' ) . "\n";
	}

	private static function query( array $types, int $limit, array $extra = array() ): array {
		$args = array_merge(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'has_password'           => false,
				'ignore_sticky_posts'    => true,
				'posts_per_page'         => $limit,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'post__not_in'           => array_map( 'intval', (array) apply_filters( 'tseo_sitemap_excluded_ids', array(), '' ) ),
				'meta_query'             => array(
					'relation' => 'OR',
					array( 'key' => '_tseo_noindex', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_tseo_noindex', 'value' => '1', 'compare' => '!=' ),
				),
			),
			$extra
		);
		return ( new \WP_Query( $args ) )->posts;
	}

	public static function build(): string {
		$types = self::post_types();
		$limit = max( 5, min( 100, (int) Settings::get( 'llms_limit', 20 ) ) );
		$out   = '# ' . Templates::plain( get_bloginfo( 'name' ) ) . "\n\n";

		$tagline = Templates::plain( get_bloginfo( 'description' ) );
		if ( '' !== $tagline ) {
			$out .= '> ' . $tagline . "\n\n";
		}
		$intro = trim( (string) Settings::get( 'llms_intro' ) );
		if ( '' !== $intro ) {
			$out .= $intro . "\n\n";
		}
		if ( ! $types ) {
			return $out;
		}

		// Key pages first (marked in the editor), then the latest content of each type.
		$key_posts = self::query(
			$types,
			50,
			array(
				'meta_query' => array(
					'relation' => 'AND',
					array( 'key' => '_tseo_llms', 'value' => '1' ),
					array(
						'relation' => 'OR',
						array( 'key' => '_tseo_noindex', 'compare' => 'NOT EXISTS' ),
						array( 'key' => '_tseo_noindex', 'value' => '1', 'compare' => '!=' ),
					),
				),
			)
		);
		$used = array();
		if ( $key_posts ) {
			$out .= '## ' . __( 'Key pages', 'total-seo' ) . "\n\n";
			foreach ( $key_posts as $post ) {
				$out   .= self::line( $post );
				$used[] = $post->ID;
			}
			$out .= "\n";
		}

		if ( Settings::get( 'llms_pillar_only' ) ) {
			return rtrim( $out ) . "\n";
		}

		foreach ( $types as $type ) {
			$skip  = array_merge( $used, array_map( 'intval', (array) apply_filters( 'tseo_sitemap_excluded_ids', array(), $type ) ) );
			$posts = self::query( array( $type ), $limit, $skip ? array( 'post__not_in' => $skip ) : array() );
			if ( ! $posts ) {
				continue;
			}
			$object = get_post_type_object( $type );
			$out   .= '## ' . ( $object ? $object->labels->name : $type ) . "\n\n";
			foreach ( $posts as $post ) {
				$out .= self::line( $post );
			}
			$out .= "\n";
		}
		return rtrim( $out ) . "\n";
	}
}
