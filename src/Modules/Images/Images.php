<?php
namespace TotalSEO\Modules\Images;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Alt text, title, caption and description for images, generated locally
 * (no external service) from the file name and the post the image belongs to.
 */
final class Images {

	public function register(): void {
		add_action( 'add_attachment', array( $this, 'on_upload' ) );
		if ( ! is_admin() && Settings::get( 'images_runtime_alt' ) ) {
			add_filter( 'wp_get_attachment_image_attributes', array( $this, 'runtime_alt' ), 10, 2 );
		}
	}

	public function on_upload( int $id ): void {
		if ( Settings::get( 'images_auto' ) && wp_attachment_is_image( $id ) ) {
			self::fill( $id );
		}
	}

	/** Show a generated alt on the front end when an image has none (nothing is saved). */
	public function runtime_alt( array $attr, \WP_Post $attachment ): array {
		if ( empty( $attr['alt'] ) ) {
			$text = self::compose( $attachment );
			if ( '' !== $text ) {
				$attr['alt'] = $text;
			}
		}
		return $attr;
	}

	/** Readable name from the file name; empty for camera-style names (IMG_1234). */
	private static function name_from_file( \WP_Post $att ): string {
		$file = get_attached_file( $att->ID );
		$base = $file ? pathinfo( $file, PATHINFO_FILENAME ) : '';
		$base = (string) preg_replace( '/-(scaled|rotated|\d+x\d+)$/i', '', $base );
		$base = trim( (string) preg_replace( '/[\s_\-.]+/', ' ', $base ) );
		if ( '' === $base || preg_match( '/^(img|dsc|dscn|dscf|pxl|image|imagen|photo|foto|screenshot|captura|whatsapp image)?[\s\d]*(at[\s\d.]*)?$/i', $base ) ) {
			return '';
		}
		return mb_strtoupper( mb_substr( $base, 0, 1 ) ) . mb_substr( $base, 1 );
	}

	public static function compose( \WP_Post $att ): string {
		$name   = self::name_from_file( $att );
		$parent = $att->post_parent ? trim( wp_strip_all_tags( get_the_title( $att->post_parent ) ) ) : '';
		switch ( (string) Settings::get( 'images_source' ) ) {
			case 'filename':
				return '' !== $name ? $name : $parent;
			case 'parent':
				return '' !== $parent ? $parent : $name;
			default:
				if ( '' === $parent || '' === $name || false !== mb_stripos( $parent, $name ) ) {
					return '' !== $parent ? $parent : $name;
				}
				if ( false !== mb_stripos( $name, $parent ) ) {
					return $name;
				}
				return $parent . ' - ' . $name;
		}
	}

	/** Fill empty fields only. WordPress sets the title to the raw file name, which counts as empty. */
	public static function fill( int $id ): bool {
		$att = get_post( $id );
		if ( ! $att || 'attachment' !== $att->post_type ) {
			return false;
		}
		$text = self::compose( $att );
		if ( '' === $text ) {
			return false;
		}
		$alt = $text;
		if ( self::ai_on() && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
			$ai  = \TotalSEO\Modules\AI\AI::alt( $id );
			$alt = is_wp_error( $ai ) ? $text : $ai; // On any AI error the free, local text is used.
		}
		$fields  = (array) Settings::get( 'images_fields' );
		$changed = false;

		if ( ! empty( $fields['alt'] ) && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
			$changed = true;
		}

		$update = array( 'ID' => $id );
		$file   = get_attached_file( $id );
		$raw    = $file ? pathinfo( $file, PATHINFO_FILENAME ) : '';
		if ( ! empty( $fields['title'] ) && ( '' === trim( $att->post_title ) || $att->post_title === $raw ) ) {
			$update['post_title'] = $text;
		}
		if ( ! empty( $fields['caption'] ) && '' === trim( $att->post_excerpt ) ) {
			$update['post_excerpt'] = $text;
		}
		if ( ! empty( $fields['description'] ) && '' === trim( $att->post_content ) ) {
			$update['post_content'] = $text;
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
			$changed = true;
		}
		return $changed;
	}

	private static function missing_sql( string $select, string $tail = '' ): string {
		global $wpdb;
		return "SELECT $select FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
			WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'
			AND (m.meta_value IS NULL OR m.meta_value = '') $tail";
	}

	public static function missing_alt_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( self::missing_sql( 'COUNT(*)' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Process one batch of images without alt text, newest first, starting below $before.
	 * Images that cannot get a text (camera-style name, no parent) are skipped, so a cursor is used.
	 *
	 * @return array{done:int,last:int} `last` is the cursor for the next batch, 0 when finished.
	 */
	public static function ai_on(): bool {
		return (bool) Settings::get( 'images_ai' ) && Settings::module_enabled( 'ai' ) && \TotalSEO\Modules\AI\Client::ready();
	}

	public static function bulk( int $before = 0, int $limit = 200 ): array {
		global $wpdb;
		$limit = self::ai_on() ? 3 : max( 1, $limit ); // One AI request per image: small steps.
		$tail  = ( $before > 0 ? $wpdb->prepare( 'AND p.ID < %d ', $before ) : '' ) . 'ORDER BY p.ID DESC LIMIT ' . $limit; // phpcs:ignore WordPress.DB
		$ids   = array_map( 'intval', $wpdb->get_col( self::missing_sql( 'p.ID', $tail ) ) ); // phpcs:ignore WordPress.DB
		$done  = 0;
		foreach ( $ids as $id ) {
			if ( self::fill( $id ) ) {
				++$done;
			}
		}
		return array( 'done' => $done, 'last' => count( $ids ) === $limit ? (int) end( $ids ) : 0 );
	}
}
