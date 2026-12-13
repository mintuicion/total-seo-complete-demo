<?php
/**
 * Page-builder compatibility: detect builder editing screens and read the real text of builder pages.
 *
 * Divi, WPBakery and Avada keep shortcodes in post_content; Elementor and Beaver Builder keep rendered
 * HTML there; Bricks, Oxygen and Breakdance keep their data in post meta and often leave post_content empty.
 *
 * @package TotalSEO
 */

namespace TotalSEO\Support;

defined( 'ABSPATH' ) || exit;

final class Builders {

	/** Post meta keys where builders keep their content (JSON or serialized). */
	const META_KEYS = array(
		'_elementor_data',
		'_bricks_page_content_2',
		'ct_builder_json',
		'ct_builder_shortcodes',
		'_breakdance_data',
		'_fl_builder_data',
		'_brizy_page_data',
		'_themify_builder_settings_json',
	);

	/** Keys inside builder data whose values are visible text. */
	const TEXT_KEYS = array(
		'title', 'editor', 'text', 'description', 'content', 'heading', 'subtitle', 'caption',
		'ct_content', 'html', 'alt', 'button_text', 'tab_title', 'tab_content', 'excerpt', 'quote',
	);

	/** Query arguments that mean "a builder is open here". */
	const EDIT_ARGS = array(
		'elementor-preview', 'et_fb', 'et_pb_preview', 'vc_editable', 'vc_action', 'fl_builder', 'ct_builder',
		'oxygen_iframe', 'breakdance', 'breakdance_iframe', 'brizy-edit', 'brizy-edit-iframe', 'tve', 'fb-edit',
		'fusion_builder', 'fusion_builder_live', 'tb-preview', 'themify_builder', 'siteorigin_panels_live_editor',
		'customize_changeset_uuid', 'preview_id', 'ppb_preview', 'zionbuilder-preview', 'uxb_app', 'op3editor',
	);

	/** True while a visual builder, live preview or the customizer renders the page. Optimizers must stay out of it. */
	public static function editing(): bool {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$hit = false;
		// phpcs:ignore WordPress.Security.NonceVerification -- read only, nothing is saved from these arguments.
		$get = isset( $_GET ) && is_array( $_GET ) ? $_GET : array();
		foreach ( self::EDIT_ARGS as $a ) {
			if ( isset( $get[ $a ] ) ) {
				$hit = true;
				break;
			}
		}
		if ( ! $hit && isset( $get['bricks'] ) && 'run' === $get['bricks'] ) {
			$hit = true;
		}
		if ( ! $hit && function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			$hit = true;
		}
		return $cache = (bool) apply_filters( 'tseo_builder_editing', $hit );
	}

	/** Visible text of a post, including builder data. Plain text, whitespace collapsed. */
	public static function text( object $post ): string {
		$html = self::html( $post );
		return self::plain( $html );
	}

	/** HTML-ish source of a post: its content plus any text found in builder meta. */
	public static function html( object $post ): string {
		$out = self::unwrap( (string) $post->post_content );
		foreach ( self::META_KEYS as $key ) {
			$raw = get_post_meta( $post->ID, $key, true );
			if ( '' === $raw || array() === $raw || null === $raw || false === $raw ) {
				continue;
			}
			$strings = array();
			self::collect( self::decode( $raw ), $strings, 0 );
			if ( $strings ) {
				$out .= "\n" . implode( "\n", $strings );
			}
		}
		return (string) apply_filters( 'tseo_builder_html', self::unwrap( $out ), $post );
	}

	/** Remove shortcode tags but keep the text between them (Divi, WPBakery, Avada). Pure. */
	public static function unwrap( string $content ): string {
		$content = preg_replace( '/\[\/?[a-zA-Z_][\w\-]*(?:\s[^\]]*)?\]/s', ' ', $content );
		return (string) $content;
	}

	/** Collapse markup into plain text. Pure apart from WordPress string helpers. */
	public static function plain( string $html ): string {
		$html = preg_replace( '/<(script|style)\b.*?<\/\1>/is', ' ', $html );
		$html = preg_replace( '/<[^>]*>/', ' ', (string) $html );
		$html = html_entity_decode( (string) $html, ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $html ) );
	}

	/** @param mixed $raw */
	private static function decode( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		$raw = (string) $raw;
		$j   = json_decode( $raw, true );
		if ( is_array( $j ) ) {
			return $j;
		}
		if ( is_serialized( $raw ) ) {
			$u = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions
			return is_array( $u ) ? $u : array();
		}
		// Oxygen shortcodes and similar plain strings.
		return array( 'text' => $raw );
	}

	/** Walk builder data and gather whitelisted text values. Depth and size capped. */
	public static function collect( $node, array &$out, int $depth ): void {
		if ( $depth > 40 || count( $out ) > 4000 || ! is_array( $node ) ) {
			return;
		}
		foreach ( $node as $k => $v ) {
			if ( is_array( $v ) ) {
				self::collect( $v, $out, $depth + 1 );
			} elseif ( is_string( $v ) && '' !== trim( $v ) && is_string( $k ) && in_array( $k, self::TEXT_KEYS, true ) && ! preg_match( '/^(https?:)?\/\/\S+$/', trim( $v ) ) ) {
				$out[] = $v;
			}
		}
	}
}
