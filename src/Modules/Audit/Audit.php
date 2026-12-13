<?php
namespace TotalSEO\Modules\Audit;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Whole-site SEO audit. It runs only when the button in the Audit tab is pressed, in small batches
 * driven by the browser, and reads the database only (no page is requested). Nothing runs in the background.
 */
final class Audit {

	public const RESULT = 'tseo_audit';
	public const STATE  = 'tseo_audit_state';
	private const BATCH = 40;

	/** Weight of each per-content check: the share of the score lost when every page has the problem. */
	public const WEIGHTS = array(
		'no_desc'     => 10,
		'orphan'      => 10,
		'dup_title'   => 10,
		'thin'        => 8,
		'img_alt'     => 8,
		'no_internal' => 6,
		'title_len'   => 5,
		'desc_len'    => 4,
		'h1'          => 4,
		'long_slug'   => 2,
		'no_kw'       => 0,
	);

	public function register(): void {
		// Admin only and on demand: nothing is hooked here on purpose.
	}

	public static function labels(): array {
		return array(
			'no_desc'     => __( 'No meta description and no excerpt or text to build one from', 'total-seo' ),
			'orphan'      => __( 'Orphan content: no other page links to it', 'total-seo' ),
			'dup_title'   => __( 'Same title as other content', 'total-seo' ),
			'thin'        => __( 'Thin content (under 300 words)', 'total-seo' ),
			'img_alt'     => __( 'Images without alt text', 'total-seo' ),
			'no_internal' => __( 'No internal links', 'total-seo' ),
			'title_len'   => __( 'Custom SEO title shorter than 30 or longer than 60 characters', 'total-seo' ),
			'desc_len'    => __( 'Custom meta description shorter than 120 or longer than 160 characters', 'total-seo' ),
			'h1'          => __( 'Heading 1 inside the text (the title is already the H1)', 'total-seo' ),
			'long_slug'   => __( 'URL slug longer than 75 characters', 'total-seo' ),
			'no_kw'       => __( 'No focus keyword set (information only)', 'total-seo' ),
		);
	}

	public static function result(): array {
		$r = get_option( self::RESULT, array() );
		return is_array( $r ) ? $r : array();
	}

	private static function norm( string $url ): string {
		$url = strtolower( strtok( trim( $url ), '#?' ) );
		return untrailingslashit( preg_replace( '#^https?://(www\.)?#', '', $url ) );
	}

	/** @return array{finished:bool,cursor:int,message:string} */
	public static function step( int $cursor ): array {
		global $wpdb;
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		$types = array_values( $types );
		if ( ! $types ) {
			return array( 'finished' => true, 'cursor' => 0, 'message' => '' );
		}
		$state = 0 === $cursor ? array( 'total' => 0, 'issues' => array(), 'titles' => array(), 'urls' => array(), 'links' => array() ) : (array) get_option( self::STATE, array() );
		if ( empty( $state ) ) {
			$state = array( 'total' => 0, 'issues' => array(), 'titles' => array(), 'urls' => array(), 'links' => array() );
		}
		$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_name, post_content, post_excerpt, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID > %d ORDER BY ID ASC LIMIT %d", array_merge( $types, array( $cursor, self::BATCH ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
		update_meta_cache( 'post', wp_list_pluck( $rows, 'ID' ) );
		$home = self::norm( home_url( '/' ) );

		foreach ( $rows as $p ) {
			$id   = (int) $p->ID;
			$meta = static fn( string $k ): string => (string) get_post_meta( $id, '_tseo_' . $k, true );
			$html = \TotalSEO\Support\Builders::html( $p );
			$text = \TotalSEO\Support\Builders::plain( $html );
			$wc   = str_word_count( $text );
			$flag = static function ( string $code ) use ( &$state, $id ): void {
				$state['issues'][ $code ][] = $id;
			};
			++$state['total'];
			$noindex = '1' === $meta( 'noindex' );

			if ( '' === $meta( 'desc' ) && '' === trim( $p->post_excerpt ) && $wc < 20 ) {
				$flag( 'no_desc' );
			}
			$len = mb_strlen( $meta( 'title' ) );
			if ( $len && ( $len < 30 || $len > 60 ) ) {
				$flag( 'title_len' );
			}
			$len = mb_strlen( $meta( 'desc' ) );
			if ( $len && ( $len < 120 || $len > 160 ) ) {
				$flag( 'desc_len' );
			}
			if ( ! $noindex && $wc < 300 ) {
				$flag( 'thin' );
			}
			if ( preg_match( '/<h1\b/i', $html ) ) {
				$flag( 'h1' );
			}
			if ( strlen( $p->post_name ) > 75 ) {
				$flag( 'long_slug' );
			}
			if ( '' === $meta( 'focuskw' ) && ! $noindex ) {
				$flag( 'no_kw' );
			}
			if ( preg_match_all( '/<img\b[^>]*>/i', $html, $imgs ) ) {
				foreach ( $imgs[0] as $img ) {
					if ( ! preg_match( '/\salt=(["\'])\s*[^"\'\s][^"\']*\1/i', $img ) ) {
						$flag( 'img_alt' );
						break;
					}
				}
			}
			$internal = 0;
			if ( preg_match_all( '/<a\b[^>]*\shref=(["\'])([^"\']+)\1/i', $html, $a ) ) {
				foreach ( $a[2] as $href ) {
					if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
						$href = home_url( $href );
					}
					$n = self::norm( $href );
					if ( 0 === strpos( $n, $home ) && $n !== self::norm( (string) get_permalink( $id ) ) ) {
						++$internal;
						$state['links'][ $n ] = ( $state['links'][ $n ] ?? 0 ) + 1;
					}
				}
			}
			if ( ! $internal ) {
				$flag( 'no_internal' );
			}
			$t = mb_strtolower( '' !== $meta( 'title' ) ? $meta( 'title' ) : $p->post_title );
			if ( '' !== $t ) {
				$state['titles'][ md5( $t ) ][] = $id;
			}
			$state['urls'][ $id ] = self::norm( (string) get_permalink( $id ) );
		}

		if ( count( $rows ) < self::BATCH ) {
			self::finish( $state );
			delete_option( self::STATE );
			/* translators: %d: number of pages */
			return array( 'finished' => true, 'cursor' => 0, 'message' => sprintf( _n( '%d page checked.', '%d pages checked.', $state['total'], 'total-seo' ), $state['total'] ) );
		}
		$last = (int) end( $rows )->ID;
		update_option( self::STATE, $state, false );
		/* translators: %d: number of pages */
		return array( 'finished' => false, 'cursor' => $last, 'message' => sprintf( _n( '%d page checked…', '%d pages checked…', $state['total'], 'total-seo' ), $state['total'] ) );
	}

	private static function finish( array $state ): void {
		$front = (int) get_option( 'page_on_front' );
		foreach ( $state['titles'] as $ids ) {
			if ( count( $ids ) > 1 ) {
				foreach ( $ids as $id ) {
					$state['issues']['dup_title'][] = $id;
				}
			}
		}
		foreach ( $state['urls'] as $id => $url ) {
			if ( $id !== $front && empty( $state['links'][ $url ] ) ) {
				$state['issues']['orphan'][] = $id;
			}
		}
		$total  = max( 1, (int) $state['total'] );
		$issues = array();
		$score  = 100.0;
		foreach ( self::WEIGHTS as $code => $w ) {
			$ids = array_values( array_unique( $state['issues'][ $code ] ?? array() ) );
			if ( $ids ) {
				$issues[ $code ] = array( 'count' => count( $ids ), 'ids' => array_slice( $ids, 0, 100 ) );
				$score          -= $w * count( $ids ) / $total;
			}
		}
		$site = self::site_checks();
		foreach ( $site as $c ) {
			if ( 'ok' !== $c['status'] ) {
				$score -= $c['weight'];
			}
		}
		update_option(
			self::RESULT,
			array(
				'time'   => time(),
				'total'  => (int) $state['total'],
				'score'  => (int) max( 0, min( 100, round( $score ) ) ),
				'issues' => $issues,
				'site'   => $site,
			),
			false
		);
	}

	/** Site-wide checks. @return array<int,array{id:string,status:string,weight:int,text:string}> */
	public static function site_checks(): array {
		$m  = static fn( string $k ): bool => Settings::module_enabled( $k );
		$c  = array();
		$add = static function ( string $id, bool $ok, int $weight, string $good, string $bad ) use ( &$c ): void {
			$c[] = array( 'id' => $id, 'status' => $ok ? 'ok' : 'bad', 'weight' => $weight, 'text' => $ok ? $good : $bad );
		};
		$add( 'visible', (bool) get_option( 'blog_public' ), 40, __( 'Search engines are allowed to index the site.', 'total-seo' ), __( 'The site asks search engines not to index it (Settings → Reading). Nothing will rank until you change that.', 'total-seo' ) );
		$add( 'https', 0 === strpos( home_url(), 'https://' ), 15, __( 'The site uses HTTPS.', 'total-seo' ), __( 'The site address does not use HTTPS.', 'total-seo' ) );
		$add( 'permalinks', '' !== (string) get_option( 'permalink_structure' ), 8, __( 'Readable permalinks are on.', 'total-seo' ), __( 'Permalinks are plain (?p=123). Use a readable structure in Settings → Permalinks.', 'total-seo' ) );
		$add( 'sitemap', $m( 'sitemap' ), 10, __( 'The XML sitemap is on.', 'total-seo' ), __( 'The XML sitemap module is off.', 'total-seo' ) );
		$add( 'meta', $m( 'meta' ), 10, __( 'Meta tags are managed by Total SEO.', 'total-seo' ), __( 'The meta tags module is off.', 'total-seo' ) );
		$add( 'schema', $m( 'schema' ), 4, __( 'Structured data is on.', 'total-seo' ), __( 'The structured data module is off.', 'total-seo' ) );
		$add( 'og', '' !== (string) Settings::get( 'default_og_image' ), 2, __( 'A default social image is set.', 'total-seo' ), __( 'No default social image: shared pages without a featured image will have no preview.', 'total-seo' ) );
		$tag = trim( (string) get_bloginfo( 'description' ) );
		$add( 'tagline', '' !== $tag && 'Just another WordPress site' !== $tag, 2, __( 'The site has a tagline.', 'total-seo' ), __( 'The tagline is empty or the WordPress default.', 'total-seo' ) );
		return $c;
	}
}
