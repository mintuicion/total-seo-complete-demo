<?php
namespace TotalSEO\Modules\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide SEO checklist: what is set up well and what is missing, with the way to fix each item.
 * Pure: it works on a plain array of facts, so it is tested without WordPress.
 */
final class Checklist {

	/**
	 * @param array<string,mixed> $f Facts about the site (see Checklist::facts() in the admin page).
	 * @return array<int,array{id:string,group:string,ok:bool,must:bool,title:string,fix:string,tab:string}>
	 */
	public static function build( array $f ): array {
		$s   = (array) ( $f['s'] ?? array() );
		$mod = static fn( string $m ): bool => ! empty( $f['modules'][ $m ] );
		$has = static fn( string $k ): bool => '' !== trim( (string) ( $s[ $k ] ?? '' ) );
		$out = array();
		$add = static function ( string $id, string $group, bool $ok, bool $must, string $title, string $fix, string $tab = 'general' ) use ( &$out ): void {
			$out[] = array( 'id' => $id, 'group' => $group, 'ok' => $ok, 'must' => $must, 'title' => $title, 'fix' => $fix, 'tab' => $tab );
		};
		$g_basic = __( 'Basics', 'total-seo' );
		$g_meta  = __( 'Titles and descriptions', 'total-seo' );
		$g_index = __( 'Indexing', 'total-seo' );
		$g_data  = __( 'Structured data and social', 'total-seo' );
		$g_cont  = __( 'Content', 'total-seo' );
		$g_tech  = __( 'Speed and technical', 'total-seo' );
		$g_goog  = __( 'Google and measurement', 'total-seo' );
		$g_shop  = __( 'Online shop', 'total-seo' );

		// Basics.
		$add( 'public', $g_basic, ! empty( $f['public'] ), true, __( 'Search engines are allowed to index the site', 'total-seo' ), __( 'In Settings, Reading, untick "Discourage search engines from indexing this site". Nothing else matters while it is ticked.', 'total-seo' ), 'general' );
		$add( 'https', $g_basic, ! empty( $f['https'] ), true, __( 'The site uses HTTPS', 'total-seo' ), __( 'Install an SSL certificate (most hosts give one free), then set both addresses in Settings, General to https://. Google prefers secure pages.', 'total-seo' ), 'general' );
		$add( 'pretty', $g_basic, ! empty( $f['pretty'] ), true, __( 'Readable permalinks (not ?p=123)', 'total-seo' ), __( 'In Settings, Permalinks, choose "Post name". Addresses with words rank and get clicked better. If you change it on a live site, keep the redirects module on.', 'total-seo' ), 'redirects' );
		$add( 'tagline', $g_basic, '' !== trim( (string) ( $f['tagline'] ?? '' ) ) && 'Just another WordPress site' !== trim( (string) ( $f['tagline'] ?? '' ) ), true, __( 'The site has its own tagline', 'total-seo' ), __( 'In Settings, General, write a short tagline that says what the site is about. It is used in the home page title.', 'total-seo' ), 'general' );
		$other = (string) ( $f['other_seo'] ?? '' );
		$add( 'other', $g_basic, '' === $other, true, '' === $other ? __( 'Only one SEO plugin is active', 'total-seo' ) : sprintf( /* translators: %s: plugin name */ __( 'Another SEO plugin is active (%s)', 'total-seo' ), $other ), __( 'Two SEO plugins print duplicated titles and tags. Use the Import tab to bring over your data, then deactivate the other plugin.', 'total-seo' ), 'import' );

		// Titles and descriptions.
		$add( 'meta', $g_meta, $mod( 'meta' ), true, __( 'Meta tags module is on', 'total-seo' ), __( 'Turn on the Meta tags module in General: it prints the title, description, canonical and robots tags.', 'total-seo' ), 'general' );
		$add( 'title_tpl', $g_meta, false !== strpos( (string) ( $s['title_template'] ?? '' ), '%%title%%' ), true, __( 'The title template contains the page title', 'total-seo' ), __( 'In General, use a title template such as "%%title%% %%sep%% %%sitename%%" so each page has a different title.', 'total-seo' ), 'general' );
		$add( 'title_home', $g_meta, $has( 'title_home' ), true, __( 'The home page has its own title', 'total-seo' ), __( 'In General, write the home page title: your brand plus the main thing you offer, up to about 60 characters.', 'total-seo' ), 'general' );
		$add( 'desc_tpl', $g_meta, $has( 'desc_template' ), true, __( 'A default meta description is built when you do not write one', 'total-seo' ), __( 'In General, set the description template (the default %%excerpt%% works). Better still: write a unique description for your main pages in the panel under the editor.', 'total-seo' ), 'general' );
		if ( isset( $f['audit']['issues'] ) ) {
			$n = count( (array) ( $f['audit']['issues']['no_desc'] ?? array() ) );
			$add( 'no_desc', $g_meta, 0 === $n, true, 0 === $n ? __( 'Every page has a meta description or text to build one', 'total-seo' ) : sprintf( /* translators: %d: pages */ _n( '%d page has no meta description', '%d pages have no meta description', $n, 'total-seo' ), $n ), __( 'Open the Audit tab to see which pages, or use the AI autopilot to write them all in one go.', 'total-seo' ), 'audit' );
			$n = count( (array) ( $f['audit']['issues']['dup_title'] ?? array() ) );
			$add( 'dup_title', $g_meta, 0 === $n, true, 0 === $n ? __( 'No duplicated titles', 'total-seo' ) : sprintf( /* translators: %d: pages */ _n( '%d page shares its title with another', '%d pages share their title with another', $n, 'total-seo' ), $n ), __( 'Give each page its own title in the panel under the editor. Search engines struggle to choose between identical titles.', 'total-seo' ), 'audit' );
		}

		// Indexing.
		$add( 'sitemap', $g_index, $mod( 'sitemap' ) && empty( $f['sitemap_file'] ), true, __( 'XML sitemap is generated and up to date', 'total-seo' ), ! empty( $f['sitemap_file'] ) ? __( 'A physical sitemap.xml file exists and hides the generated one. Delete it from your site root.', 'total-seo' ) : __( 'Turn on the Sitemap module, then submit /sitemap.xml in Google Search Console.', 'total-seo' ), 'files' );
		$add( 'robots', $g_index, $mod( 'robots' ) && empty( $f['robots_file'] ), true, __( 'robots.txt is generated and points to the sitemap', 'total-seo' ), ! empty( $f['robots_file'] ) ? __( 'A physical robots.txt file exists and hides the generated one. Delete it from your site root.', 'total-seo' ) : __( 'Turn on the Robots module so robots.txt includes the sitemap address and your rules.', 'total-seo' ), 'files' );
		$add( 'redirects', $g_index, $mod( 'redirects' ), true, __( 'Redirects and the 404 log are on', 'total-seo' ), __( 'Turn on the Redirects module: it creates a 301 when you change an address and shows which broken addresses visitors ask for.', 'total-seo' ), 'redirects' );
		$add( 'noindex_thin', $g_index, ! empty( $s['noindex_search'] ) && ! empty( $s['noindex_date'] ), true, __( 'Search results and date archives are kept out of the index', 'total-seo' ), __( 'In Content types, set search results and date archives to noindex: they are thin and duplicate your content.', 'total-seo' ), 'content' );
		$add( 'breadcrumbs', $g_index, $mod( 'breadcrumbs' ), false, __( 'Breadcrumbs help visitors and search engines', 'total-seo' ), __( 'Turn on the Breadcrumbs module and place the shortcode or block in your theme; it also adds breadcrumb data.', 'total-seo' ), 'general' );
		$add( 'indexnow', $g_index, $mod( 'indexnow' ), false, __( 'IndexNow tells Bing and others about new pages at once', 'total-seo' ), __( 'Turn on the IndexNow module. Google does not use it, but Bing, Yandex and others do.', 'total-seo' ), 'general' );
		$add( 'llms', $g_index, $mod( 'llms' ), false, __( 'llms.txt helps AI assistants understand the site', 'total-seo' ), __( 'Turn on the llms.txt module and write a short introduction. It is a new, optional standard.', 'total-seo' ), 'llms' );
		if ( ! empty( $f['multilang'] ) ) {
			$add( 'hreflang', $g_index, $mod( 'hreflang' ), true, __( 'hreflang links connect your translations', 'total-seo' ), __( 'A multilingual plugin is active: turn on the Hreflang module so Google shows each visitor the right language.', 'total-seo' ), 'general' );
		}

		// Structured data and social.
		$add( 'schema', $g_data, $mod( 'schema' ), true, __( 'Schema.org structured data is on', 'total-seo' ), __( 'Turn on the Schema module: it helps Google show rich results (stars, FAQ, products, breadcrumbs).', 'total-seo' ), 'schema' );
		if ( $mod( 'schema' ) ) {
			$add( 'schema_name', $g_data, $has( 'schema_name' ), true, __( 'The business or person name is set', 'total-seo' ), __( 'In Schema, fill in the name of the organisation or person behind the site: it feeds Google\'s knowledge panel.', 'total-seo' ), 'schema' );
			$add( 'schema_logo', $g_data, $has( 'schema_logo' ), false, __( 'A logo is set for the organisation', 'total-seo' ), __( 'In Schema, add the address of your logo (square, at least 112 px).', 'total-seo' ), 'schema' );
			$add( 'schema_sameas', $g_data, $has( 'schema_same_as' ), false, __( 'Social profiles are linked', 'total-seo' ), __( 'In Schema, list your social profile addresses, one per line, so search engines connect them to your site.', 'total-seo' ), 'schema' );
		}
		$add( 'og', $g_data, ! empty( $s['og_enabled'] ), true, __( 'Open Graph and Twitter cards are on', 'total-seo' ), __( 'In Social, turn on Open Graph: links shared on social networks show a title, description and image.', 'total-seo' ), 'social' );
		$add( 'og_image', $g_data, $has( 'default_og_image' ), true, __( 'A default share image is set', 'total-seo' ), __( 'In Social, choose a default image (1200 × 630 px). It is used when a page has no image of its own.', 'total-seo' ), 'social' );

		// Content.
		$na = (int) ( $f['no_alt'] ?? 0 );
		$add( 'alt', $g_cont, 0 === $na && $mod( 'images' ), true, 0 === $na ? __( 'Images have alt text', 'total-seo' ) : sprintf( /* translators: %d: images */ _n( '%d image has no alt text', '%d images have no alt text', $na, 'total-seo' ), $na ), __( 'Turn on the Images module and run the bulk fill, or let the AI autopilot write alt texts. Alt text helps accessibility and image search.', 'total-seo' ), 'images' );
		if ( isset( $f['audit']['score'] ) ) {
			$sc = (int) $f['audit']['score'];
			$add( 'audit', $g_cont, $sc >= 80, true, sprintf( /* translators: %d: score */ __( 'Content audit score: %d / 100', 'total-seo' ), $sc ), __( 'Open the Audit tab and fix the problems with the biggest weight first: missing descriptions, orphan pages and thin content.', 'total-seo' ), 'audit' );
		} else {
			$add( 'audit_run', $g_cont, false, false, __( 'The content audit has not been run yet', 'total-seo' ), __( 'Open the Audit tab and press "Run the audit": it lists the pages with problems.', 'total-seo' ), 'audit' );
		}
		if ( isset( $f['broken'] ) ) {
			$b = (int) $f['broken'];
			$add( 'broken', $g_cont, 0 === $b, true, 0 === $b ? __( 'No broken links found in the last scan', 'total-seo' ) : sprintf( /* translators: %d: links */ _n( '%d broken link', '%d broken links', $b, 'total-seo' ), $b ), __( 'Open the Links tab, then edit or remove each broken link. They waste visitors\' time and crawl budget.', 'total-seo' ), 'links' );
		} else {
			$add( 'links_run', $g_cont, false, false, __( 'Broken links have not been scanned yet', 'total-seo' ), __( 'Turn on the Links module and run a scan.', 'total-seo' ), 'links' );
		}
		$add( 'autopilot', $g_cont, $mod( 'autopilot' ), false, __( 'The AI autopilot fills in what is missing', 'total-seo' ), __( 'Connect an AI service in the AI tab and turn on the autopilot: it writes titles, descriptions, alt texts and schema for new content.', 'total-seo' ), 'autopilot' );

		// Speed and technical.
		$add( 'cache', $g_tech, $mod( 'cache' ), true, __( 'Page cache is on', 'total-seo' ), __( 'Turn on the Page cache in Speed. Fast pages rank better and convert better.', 'total-seo' ), 'speed' );
		$add( 'lazy', $g_tech, $mod( 'speed' ) && ! empty( $s['speed_lazy'] ), true, __( 'Images load lazily', 'total-seo' ), __( 'Turn on the Speed module and lazy-load. The first image is left alone so the page shows quickly.', 'total-seo' ), 'speed' );
		$add( 'webp', $g_tech, $mod( 'converter' ), false, __( 'Images are served as WebP or AVIF', 'total-seo' ), __( 'Turn on the WebP / AVIF module: images get much lighter without a visible loss.', 'total-seo' ), 'converter' );

		// Google and measurement.
		$add( 'psi', $g_goog, $mod( 'google' ) && $has( 'google_psi_key' ), false, __( 'PageSpeed / Core Web Vitals are connected', 'total-seo' ), __( 'Create a free PageSpeed API key (the Help tab has the steps) and paste it in the Google tab.', 'total-seo' ), 'google' );
		$add( 'gsc', $g_goog, $mod( 'google' ) && $has( 'google_gsc_site' ) && $has( 'google_sa' ), true, __( 'Google Search Console is connected', 'total-seo' ), __( 'Connect Search Console in the Google tab (steps in Help) and submit the sitemap there. It tells you which queries bring visitors and which pages have errors.', 'total-seo' ), 'google' );
		$tracking = $has( 'track_gtm' ) || $has( 'track_ga4' ) || $has( 'google_ga4_property' );
		$add( 'analytics', $g_goog, $tracking, true, __( 'Visits are measured (Analytics or Tag Manager)', 'total-seo' ), __( 'In Tools, paste your GA4 measurement ID or your Tag Manager ID. Without measurement you cannot tell what works.', 'total-seo' ), 'tools' );
		if ( $has( 'track_gtm' ) || $has( 'track_ga4' ) || $has( 'track_fb' ) || $has( 'track_ads' ) ) {
			$add( 'consent', $g_goog, $mod( 'consent' ), true, __( 'Tracking tags wait for cookie consent', 'total-seo' ), __( 'Turn on the Cookies module in strict mode: tags then load only after the visitor accepts. It is required in the EU and the UK, and good practice elsewhere.', 'total-seo' ), 'consent' );
		}

		// Shop.
		if ( ! empty( $f['woo'] ) ) {
			$add( 'woo', $g_shop, $mod( 'woo' ) && $mod( 'schema' ), true, __( 'Products have structured data (price, stock, reviews)', 'total-seo' ), __( 'Turn on the WooCommerce and Schema modules: Google can then show price and availability in results.', 'total-seo' ), 'schema' );
			$add( 'feed', $g_shop, $mod( 'feed' ), false, __( 'A product feed feeds Google Merchant Center and Meta', 'total-seo' ), __( 'Turn on the Product feed module and add its address in Google Merchant Center: your products can appear free in Google Shopping.', 'total-seo' ), 'feed' );
			$add( 'short_urls', $g_shop, ! empty( $s['wp_strip_product'] ) || ! empty( $s['wp_strip_cat'] ), false, __( 'Short product and category addresses', 'total-seo' ), __( 'In Shop extras you can remove /product/ and /product-category/ from addresses. Do it before launch, or keep the redirects on.', 'total-seo' ), 'shop' );
		}
		return $out;
	}

	/** Share of the required items that are done, 0 to 100. */
	public static function score( array $items ): int {
		$must = array_filter( $items, static fn( array $i ): bool => $i['must'] );
		if ( ! $must ) {
			return 100;
		}
		$ok = count( array_filter( $must, static fn( array $i ): bool => $i['ok'] ) );
		return (int) round( 100 * $ok / count( $must ) );
	}
}
