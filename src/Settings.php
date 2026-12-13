<?php
namespace TotalSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Single option, autoloaded (no extra query) and cached per request.
 */
final class Settings {

	public const OPTION = 'total_seo_settings';

	private static ?array $cache = null;

	/** Defaults of the core plus those of the installed add-ons (filter tseo_defaults). */
	public static function defaults(): array {
		return (array) apply_filters( 'tseo_defaults', self::core_defaults() );
	}

	private static function core_defaults(): array {
		return array(
			'modules'             => array(
				'meta'      => 1,
				'metabox'   => 1,
				'sitemap'   => 1,
				'robots'    => 1,
				'redirects' => 1,
				'llms'      => 1,
				'schema'    => 1,
				'woo'       => 1,
				'images'    => 1,
				'indexnow'  => 0,
				'importer'  => 1,
				'ai'        => 0,
				'autopilot' => 0,
				'google'    => 0,
				'links'     => 0,
				'breadcrumbs' => 1,
				'hreflang'  => 0,
				'audit'     => 1,
				'contenttools' => 0,
			),
			'links_ignore'     => '',
			'google_psi_key'     => '',
			'google_sa'           => '',
			'google_gsc_site'     => '',
			'google_ga4_property' => '',
			'google_rank_track'   => 0,
			'breadcrumbs_sep'     => '›',
			'hreflang_lang'       => '',
			'hreflang_home'       => '',
			'ct_types'            => array( 'post' ),
			'ct_toc'              => 1,
			'ct_toc_auto'         => 1,
			'ct_toc_min'          => 3,
			'ct_toc_levels'       => '2-3',
			'ct_toc_title'        => '',
			'ct_related'          => 1,
			'ct_related_count'    => 3,
			'ct_related_by'       => 'both',
			'ct_related_title'    => '',
			'ct_share'            => 1,
			'ct_share_pos'        => 'after',
			'ct_share_nets'       => array( 'facebook', 'x', 'linkedin', 'whatsapp', 'email' ),
			'ct_readtime'         => 1,
			'ct_readtime_auto'    => 0,
			'ct_wpm'              => 200,
			// Media.
			'ai_vision'          => 0,
			'images_ai'          => 0,
			'ai_provider'         => 'claude',
			'ai_key'              => '',
			'ai_model'            => '',
			'ai_endpoint'         => '',
			'ai_lang'             => 'auto',
			'ap_fill_auto'        => 1,
			'ap_fill_types'       => array( 'post', 'page' ),
			'ap_fill_social'      => 1,
			'ap_fill_schema'      => 1,
			'ap_fill_images'      => 1,
			'ap_fill_terms'       => 1,
			'ap_blog_on'          => 0,
			'ap_blog_freq'        => 'daily',
			'ap_blog_status'      => 'draft',
			'ap_blog_author'      => 0,
			'ap_blog_words'       => 1200,
			'ap_blog_tone'        => '',
			'ap_blog_instr'       => '',
			'ap_blog_links'       => 1,
			'ap_blog_links_max'   => 5,
			'ap_blog_queue'       => '',
			'ap_img_provider'     => 'none',
			'ap_img_key'          => '',
			'ap_img_model'        => '',
			'ap_img_account'      => '',
			'ap_img_endpoint'     => '',
			'ap_img_style'        => 'Editorial photograph, natural light, realistic, 16:9',
			'images_auto'         => 1,
			'images_source'       => 'both',
			'images_runtime_alt'  => 1,
			'images_fields'       => array(
				'alt'         => 1,
				'title'       => 1,
				'caption'     => 0,
				'description' => 0,
			),
			'indexnow_key'        => '',
			'schema_entity'       => 'Organization',
			'schema_name'         => '',
			'schema_logo'         => '',
			'schema_same_as'      => '',
			'schema_search'       => 1,
			'schema_breadcrumbs'  => 1,
			'schema_defaults'     => array(
				'post' => 'BlogPosting',
				'page' => '',
			),
			'separator'           => '-',
			'title_template'      => '%%title%% %%sep%% %%sitename%%',
			'title_home'          => '%%sitename%% %%sep%% %%tagline%%',
			'title_archive'       => '%%term%% %%sep%% %%sitename%%',
			'desc_template'       => '%%excerpt%%',
			'og_enabled'          => 1,
			'twitter_card'        => 'summary_large_image',
			'twitter_site'        => '',
			'default_og_image'    => '',
			'noindex_post_types'  => array(),
			'noindex_taxonomies'  => array(),
			'noindex_author'      => 0,
			'noindex_date'        => 1,
			'noindex_search'      => 1,
			'sitemap_post_types'  => array(),
			'sitemap_taxonomies'  => array( 'category' ),
			'sitemap_per_page'    => 1000,
			'robots_custom'       => '',
			'robots_block_ai'     => array(),
			'htaccess'            => array(
				'gzip'    => 0,
				'cache'   => 0,
				'headers' => 0,
				'protect' => 0,
				'xmlrpc'  => 0,
				'images'  => 0,
			),
			'llms_intro'          => '',
			'llms_post_types'     => array(),
			'llms_limit'          => 20,
			'llms_pillar_only'    => 0,
			'redirect_on_slug'    => 1,
			'log_404'             => 1,
			'delete_on_uninstall' => 0,
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$saved  = get_option( self::OPTION, array() );
			$saved  = is_array( $saved ) ? $saved : array();
			$merged = array_replace_recursive( self::defaults(), $saved );
			// Lists must be replaced as a whole, not merged by index (an empty saved list means "none").
			$lists = (array) apply_filters( 'tseo_list_keys', array( 'noindex_post_types', 'noindex_taxonomies', 'sitemap_post_types', 'sitemap_taxonomies', 'robots_block_ai', 'llms_post_types', 'ap_fill_types', 'ct_types', 'ct_share_nets' ) );
			foreach ( $lists as $list ) {
				if ( array_key_exists( $list, $saved ) ) {
					$merged[ $list ] = (array) $saved[ $list ];
				}
			}
			self::$cache = $merged;
		}
		return self::$cache;
	}

	public static function get( string $key, $default = null ) {
		$all = self::all();
		return $all[ $key ] ?? $default;
	}

	public static function save( array $settings ): void {
		update_option( self::OPTION, $settings, true ); // Autoloaded: read with the rest of the options in the one query WordPress already makes, instead of a query of its own on every page.
		self::$cache = null;
	}

	public static function module_enabled( string $module ): bool {
		$modules = self::get( 'modules', array() );
		return ! empty( $modules[ $module ] ) && Plugin::has( $module ); // A module of an add-on that is not installed counts as off.
	}
}
