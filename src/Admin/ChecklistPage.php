<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Audit\Audit;
use TotalSEO\Modules\Audit\Checklist;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** SEO checklist tab: what is done, what is missing and how to fix it. */
final class ChecklistPage {

	/** @var array<string,string> */
	private array $tabs;

	/** @param array<string,string> $tabs Tabs that exist now, so links never point to a hidden one. */
	public function __construct( array $tabs ) {
		$this->tabs = $tabs;
	}

	private static function facts(): array {
		global $wpdb;
		$other = '';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$other = 'Yoast SEO';
		} elseif ( defined( 'RANK_MATH_VERSION' ) ) {
			$other = 'Rank Math';
		} elseif ( defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEOP_VERSION' ) ) {
			$other = 'All in One SEO';
		}
		$alt = get_transient( 'tseo_chk_alt' );
		if ( false === $alt ) {
			$alt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR m.meta_value = '' )" ); // phpcs:ignore WordPress.DB
			set_transient( 'tseo_chk_alt', $alt, 10 * MINUTE_IN_SECONDS );
		}
		$mods = array();
		foreach ( array( 'meta', 'sitemap', 'robots', 'redirects', 'breadcrumbs', 'indexnow', 'llms', 'hreflang', 'schema', 'images', 'autopilot', 'cache', 'speed', 'converter', 'google', 'consent', 'woo', 'feed', 'links', 'audit' ) as $m ) {
			$mods[ $m ] = Settings::module_enabled( $m );
		}
		$broken = null;
		if ( $mods['links'] && false !== get_option( 'tseo_links_broken' ) ) {
			$b      = get_option( 'tseo_links_broken' );
			$broken = is_array( $b ) ? count( $b ) : 0;
		}
		$audit = $mods['audit'] ? Audit::result() : array();
		return array(
			'public'       => '0' !== (string) get_option( 'blog_public', '1' ),
			'https'        => 0 === strpos( home_url(), 'https://' ),
			'pretty'       => '' !== (string) get_option( 'permalink_structure' ),
			'tagline'      => (string) get_option( 'blogdescription' ),
			'other_seo'    => $other,
			'robots_file'  => file_exists( ABSPATH . 'robots.txt' ),
			'sitemap_file' => file_exists( ABSPATH . 'sitemap.xml' ),
			'multilang'    => defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'pll_languages_list' ) || class_exists( 'TRP_Translate_Press' ),
			'woo'          => class_exists( 'WooCommerce' ),
			'no_alt'       => (int) $alt,
			'audit'        => $audit ? array( 'score' => (int) $audit['score'], 'issues' => (array) ( $audit['issues'] ?? array() ) ) : array(),
			'broken'       => $broken,
			'modules'      => $mods,
			's'            => Settings::all(),
		);
	}

	public function render(): void {
		$items = Checklist::build( self::facts() );
		$score = Checklist::score( $items );
		$color = $score >= 80 ? '#1a7f37' : ( $score >= 50 ? '#b26a00' : '#b32d2e' );
		echo '<p>' . esc_html__( 'A quick review of the SEO basics of your site and of what Total SEO can do for it. Green items are done; for the rest, you get the reason and the way to fix it.', 'total-seo' ) . '</p>';
		echo '<p><span style="font-size:42px;font-weight:700;color:' . esc_attr( $color ) . '">' . (int) $score . '%</span> <span class="description">' . esc_html__( 'of the required items are done', 'total-seo' ) . '</span></p>';
		echo '<div style="max-width:420px;height:10px;background:#e5e7eb;border-radius:5px;overflow:hidden;margin-bottom:18px"><div style="width:' . (int) $score . '%;height:100%;background:' . esc_attr( $color ) . '"></div></div>';
		$groups = array();
		foreach ( $items as $i ) {
			$groups[ $i['group'] ][] = $i;
		}
		foreach ( $groups as $name => $list ) {
			$done = count( array_filter( $list, static fn( array $i ): bool => $i['ok'] ) );
			echo '<h2>' . esc_html( $name ) . ' <span class="description" style="font-weight:400">(' . (int) $done . '/' . count( $list ) . ')</span></h2><ul style="margin:0 0 8px">';
			foreach ( $list as $i ) {
				$icon = $i['ok'] ? '✅' : ( $i['must'] ? '❌' : '💡' );
				echo '<li style="margin:7px 0">' . esc_html( $icon ) . ' <strong>' . esc_html( $i['title'] ) . '</strong>';
				if ( ! $i['ok'] ) {
					$tab = isset( $this->tabs[ $i['tab'] ] ) ? $i['tab'] : 'general';
					echo ( $i['must'] ? '' : ' <em class="description">(' . esc_html__( 'optional', 'total-seo' ) . ')</em>' ) . '<br><span style="margin-left:26px;display:inline-block;max-width:760px">' . esc_html( $i['fix'] ) . ' <a href="' . esc_url( add_query_arg( array( 'page' => 'total-seo', 'tab' => $tab ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Go there', 'total-seo' ) . ' →</a></span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
	}
}
