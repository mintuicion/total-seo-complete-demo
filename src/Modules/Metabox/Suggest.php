<?php
namespace TotalSEO\Modules\Metabox;

defined( 'ABSPATH' ) || exit;

/** Internal link suggestions in the editor: published content related to the focus keyword and title. */
final class Suggest {

	public function register(): void {
		add_action( 'wp_ajax_tseo_suggest', array( $this, 'handle' ) );
	}

	public function handle(): void {
		check_ajax_referer( 'tseo_suggest', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'total-seo' ), 403 );
		}
		$id      = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		$kw      = isset( $_POST['kw'] ) ? sanitize_text_field( wp_unslash( $_POST['kw'] ) ) : '';
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? mb_substr( wp_strip_all_tags( wp_unslash( $_POST['content'] ) ), 0, 20000 ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_send_json_success( self::find( $id, $kw, $title, $content ) );
	}

	/** @return array<int,array{title:string,url:string,type:string,anchor:string}> */
	public static function find( int $exclude, string $keyword, string $title, string $content ): array {
		$terms = self::terms( $keyword . ' ' . $title );
		if ( ! $terms ) {
			return array();
		}
		$queries = array_filter( array_merge( array( trim( $keyword ) ), array_slice( $terms, 0, 4 ) ) );
		$types   = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		$score = array();
		foreach ( array_unique( $queries ) as $q ) {
			$ids = get_posts( array( 'post_type' => array_values( $types ), 'post_status' => 'publish', 's' => $q, 'posts_per_page' => 20, 'post__not_in' => array( $exclude ), 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'relevance' ) );
			foreach ( $ids as $pid ) {
				$score[ $pid ] = ( $score[ $pid ] ?? 0 ) + ( $q === trim( $keyword ) ? 3 : 1 );
			}
		}
		arsort( $score );
		$out = array();
		foreach ( array_slice( array_keys( $score ), 0, 25 ) as $pid ) {
			$url = (string) get_permalink( $pid );
			if ( '' === $url || false !== strpos( $content, $url ) ) {
				continue;
			}
			$t      = wp_strip_all_tags( get_the_title( $pid ) );
			$anchor = '';
			foreach ( array_merge( array( trim( $keyword ) ), self::terms( $t ) ) as $cand ) {
				if ( '' !== $cand && false !== mb_stripos( $content, $cand ) && mb_strlen( $cand ) > mb_strlen( $anchor ) ) {
					$anchor = $cand;
				}
			}
			$out[] = array( 'title' => $t, 'url' => $url, 'type' => (string) get_post_type( $pid ), 'anchor' => $anchor );
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}

	/** Significant words (4+ letters, not stop words) ordered by length. @return string[] */
	public static function terms( string $text ): array {
		$stop  = array( 'para', 'como', 'esto', 'esta', 'este', 'pero', 'with', 'that', 'this', 'from', 'your', 'have', 'what', 'when', 'dans', 'pour', 'avec', 'mais', 'eine', 'oder', 'nicht', 'sind', 'della', 'delle', 'sono', 'come', 'uma', 'como', 'mais', 'sobre', 'entre' );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		$words = array_values( array_unique( array_filter( $words, static fn( $w ) => mb_strlen( $w ) >= 4 && ! in_array( $w, $stop, true ) ) ) );
		usort( $words, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );
		return $words;
	}
}
