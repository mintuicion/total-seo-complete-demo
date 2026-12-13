<?php
namespace TotalSEO\Support;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Template variables (%%title%%, %%sitename%%...) and the automatic
 * defaults for titles and descriptions, as Yoast does it.
 */
final class Templates {

	public const META_TITLE = '_tseo_title';
	public const META_DESC  = '_tseo_desc';

	public static function replace( string $template, array $ctx = array() ): string {
		$sep = (string) Settings::get( 'separator', '-' );
		$map = array(
			'%%sitename%%'     => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'%%tagline%%'      => wp_strip_all_tags( get_bloginfo( 'description' ) ),
			'%%sep%%'          => $sep,
			'%%title%%'        => $ctx['title'] ?? '',
			'%%excerpt%%'      => $ctx['excerpt'] ?? '',
			'%%category%%'     => $ctx['category'] ?? '',
			'%%date%%'         => $ctx['date'] ?? '',
			'%%author%%'       => $ctx['author'] ?? '',
			'%%term%%'         => $ctx['term'] ?? '',
			'%%searchphrase%%' => $ctx['searchphrase'] ?? '',
		);

		$out = strtr( $template, $map );
		$out = preg_replace( '/\s+/u', ' ', $out );
		$q   = preg_quote( $sep, '~' );
		$out = preg_replace( '~(\s' . $q . '\s)(?:\s*' . $q . '\s)+~u', '$1', $out );
		$out = preg_replace( '~^(\s*' . $q . '\s*)+|(\s*' . $q . '\s*)+$~u', '', $out );
		return trim( (string) $out );
	}

	public static function truncate( string $text, int $max = 155 ): string {
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t,.;:-" ) . '…';
	}

	public static function plain( string $html ): string {
		$html = strip_shortcodes( $html );
		$html = wp_strip_all_tags( $html );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $html, ENT_QUOTES, 'UTF-8' ) ) );
	}

	public static function auto_excerpt( \WP_Post $post ): string {
		if ( '' !== trim( $post->post_excerpt ) ) {
			return self::truncate( self::plain( $post->post_excerpt ) );
		}
		return self::truncate( Builders::text( $post ) );
	}

	public static function post_context( \WP_Post $post ): array {
		$category = '';
		if ( 'post' === $post->post_type ) {
			$cats = get_the_category( $post->ID );
			if ( $cats ) {
				$category = $cats[0]->name;
			}
		}
		return array(
			'title'    => self::plain( get_the_title( $post ) ),
			'excerpt'  => self::auto_excerpt( $post ),
			'category' => $category,
			'date'     => get_the_date( '', $post ),
			'author'   => get_the_author_meta( 'display_name', (int) $post->post_author ),
		);
	}

	/** Title template that applies to a post (the front page has its own). */
	public static function post_template( \WP_Post $post ): string {
		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
		return (string) Settings::get( $is_front ? 'title_home' : 'title_template' );
	}

	/** Default (no custom field) title, used as placeholder in the metabox. */
	public static function default_post_title( \WP_Post $post ): string {
		return self::replace( self::post_template( $post ), self::post_context( $post ) );
	}

	public static function default_post_description( \WP_Post $post ): string {
		return self::replace( (string) Settings::get( 'desc_template' ), self::post_context( $post ) );
	}

	public static function post_title( \WP_Post $post ): string {
		$custom = (string) get_post_meta( $post->ID, self::META_TITLE, true );
		$tpl    = '' !== trim( $custom ) ? $custom : self::post_template( $post );
		return self::replace( $tpl, self::post_context( $post ) );
	}

	public static function post_description( \WP_Post $post ): string {
		$custom = (string) get_post_meta( $post->ID, self::META_DESC, true );
		$tpl    = '' !== trim( $custom ) ? $custom : (string) Settings::get( 'desc_template' );
		return self::replace( $tpl, self::post_context( $post ) );
	}
}
