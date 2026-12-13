<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Cache\Cache;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Speed tab: page cache and front-end optimizations. */
final class SpeedPage {

	private array $s = array();

	private function cb( string $name, string $label, string $help = '' ): void {
		printf( '<label style="display:block;margin:3px 0"><input type="checkbox" name="%s" value="1"%s /> %s</label>', esc_attr( $name ), checked( ! empty( $this->s[ $name ] ), true, false ), esc_html( $label ) );
		if ( '' !== $help ) {
			echo '<p class="description" style="margin:0 0 8px 24px">' . esc_html( $help ) . '</p>';
		}
	}

	private function area( string $name, string $label, string $help, string $placeholder = '' ): void {
		echo '<p><label><strong>' . esc_html( $label ) . '</strong><br /><textarea name="' . esc_attr( $name ) . '" rows="3" class="large-text code" placeholder="' . esc_attr( $placeholder ) . '">' . esc_textarea( (string) $this->s[ $name ] ) . '</textarea></label><span class="description">' . esc_html( $help ) . '</span></p>';
	}

	public function render(): void {
		$this->s = Settings::all();
		$s       = $this->s;

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_save" /><input type="hidden" name="tab" value="speed" />';
		wp_nonce_field( 'tseo_save' );

		if ( Settings::module_enabled( 'cache' ) ) {
			echo '<h2>' . esc_html__( 'Page cache', 'total-seo' ) . '</h2>';
			$conf  = Cache::conflicts();
			$hints = Cache::host_hints();
			if ( $conf ) {
				/* translators: %s: names of other cache plugins */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Another page-cache plugin is active (%s), so the Total SEO page cache is paused to avoid conflicts. Content changes still notify it. Deactivate that plugin if you want to use this cache instead.', 'total-seo' ), implode( ', ', $conf ) ) ) . '</p></div>';
			} else {
				$z = Cache::size();
				/* translators: 1: number of cached pages, 2: size in KB */
				echo '<p>' . esc_html( sprintf( __( 'Cache active. %1$d pages stored (%2$s KB).', 'total-seo' ), $z['files'], number_format_i18n( $z['bytes'] / 1024 ) ) ) . ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tseo_cache_purge' ), 'tseo_cache_purge' ) ) . '">' . esc_html__( 'Purge cache', 'total-seo' ) . '</a></p>';
			}
			if ( $hints ) {
				/* translators: %s: detected server features */
				echo '<p class="description">' . esc_html( sprintf( __( 'Detected on this server: %s. The Total SEO cache works alongside host-level caching; when content changes, LiteSpeed is told to purge too. If your host already caches pages at server level, you can leave this module off and still use the optimizations below.', 'total-seo' ), implode( ', ', $hints ) ) ) . '</p>';
			}
			echo '<p>' . esc_html__( 'Pages are cached only for visitors who are not logged in, and never for cart, checkout, account, search, 404 or pages with unknown query strings. The cache is cleared automatically when you publish or update content, approve comments, change the theme, menus, widgets or plugins.', 'total-seo' ) . '</p>';
			echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Lifetime (hours)', 'total-seo' ) . '</th><td><input type="number" min="1" max="720" name="cache_ttl" value="' . (int) $s['cache_ttl'] . '" /></td></tr><tr><th>' . esc_html__( 'Options', 'total-seo' ) . '</th><td>';
			$this->cb( 'cache_mobile', __( 'Separate cache for mobile devices', 'total-seo' ), __( 'Only needed if your theme serves different HTML to mobile visitors.', 'total-seo' ) );
			$this->cb( 'cache_preload', __( 'Preload the cache after it is purged', 'total-seo' ), __( 'Visits your pages a few at a time in the background so the first visitor is already fast.', 'total-seo' ) );
			echo '</td></tr></table>';
			$this->area( 'cache_exclude', __( 'Never cache these URLs', 'total-seo' ), __( 'One path per line; * is a wildcard. Example: /mi-cuenta/*', 'total-seo' ), '/mi-cuenta/*' );
			$this->area( 'cache_exclude_cookies', __( 'Never cache when these cookies exist', 'total-seo' ), __( 'One cookie name (or start of the name) per line. Logged-in, comment and WooCommerce cart cookies are already excluded.', 'total-seo' ) );
			echo '<p><label><strong>' . esc_html__( 'Ignored query parameters', 'total-seo' ) . '</strong><br /><input type="text" class="large-text" name="cache_ignore_params" value="' . esc_attr( $s['cache_ignore_params'] ) . '" /></label><span class="description">' . esc_html__( 'Marketing parameters that do not change the page, separated by commas. A page with any other parameter is not cached.', 'total-seo' ) . '</span></p>';
		}

		if ( Settings::module_enabled( 'speed' ) ) {
			echo '<h2>' . esc_html__( 'Optimizations', 'total-seo' ) . '</h2><p>' . esc_html__( 'Changes to the HTML apply only to visitors who are not logged in. Turn options on one at a time and check your site after each one.', 'total-seo' ) . '</p>';
			echo '<h3>' . esc_html__( 'Images and HTML', 'total-seo' ) . '</h3>';
			$this->cb( 'speed_lazy', __( 'Lazy-load images and iframes', 'total-seo' ), __( 'The first images are left alone because they are usually visible on load and should appear immediately.', 'total-seo' ) );
			echo '<p>' . esc_html__( 'Images not to lazy-load (the first ones on the page):', 'total-seo' ) . ' <input type="number" min="0" max="10" name="speed_lazy_skip" value="' . (int) $s['speed_lazy_skip'] . '" /></p>';
			$this->cb( 'speed_minify_html', __( 'Minify HTML', 'total-seo' ), __( 'Removes comments and indentation. Scripts, styles and preformatted text are left untouched.', 'total-seo' ) );

			echo '<h3>' . esc_html__( 'JavaScript', 'total-seo' ) . '</h3>';
			$this->cb( 'speed_defer', __( 'Defer JavaScript files', 'total-seo' ), __( 'Loads scripts after the page is parsed. jQuery and scripts that need inline code right after them are excluded automatically. If something breaks, add its handle below.', 'total-seo' ) );
			echo '<p><label>' . esc_html__( 'Handles never to defer (comma separated)', 'total-seo' ) . '<br /><input type="text" class="large-text" name="speed_defer_exclude" value="' . esc_attr( $s['speed_defer_exclude'] ) . '" /></label></p>';
			$this->cb( 'speed_delay', __( 'Delay selected scripts until the visitor interacts', 'total-seo' ), __( 'Best for analytics, chat widgets and ad or social scripts. Only scripts that contain one of the keywords below are delayed.', 'total-seo' ) );
			$this->area( 'speed_delay_keywords', __( 'Keywords of the scripts to delay', 'total-seo' ), __( 'One per line. Examples: googletagmanager, google-analytics, gtag(, connect.facebook.net, hotjar, tawk.to. Do not delay scripts your page needs to display.', 'total-seo' ), "googletagmanager\ngoogle-analytics" );

			$this->cb( 'speed_js_min', __( 'Minify JavaScript files', 'total-seo' ), __( 'Creates a smaller copy of each local script (comments and spaces removed, nothing renamed). Files already minified and jQuery are skipped.', 'total-seo' ) );
			$this->cb( 'speed_js_combine', __( 'Combine JavaScript files that load one after another', 'total-seo' ), __( 'Only scripts that sit side by side are merged, in the same order; an inline script between two files keeps them apart. Fewer requests, but test your site after enabling it.', 'total-seo' ) );
			$this->area( 'speed_js_exclude', __( 'Scripts to leave alone', 'total-seo' ), __( 'One part of the file address per line, for example /plugins/my-plugin/', 'total-seo' ) );
			$this->cb( 'speed_prefetch', __( 'Preload pages when the visitor hovers a link', 'total-seo' ), __( 'The next page starts loading a moment before the click. Skipped on slow connections, data-saver mode, carts, accounts and files.', 'total-seo' ) );
			$this->cb( 'speed_facade', __( 'Replace YouTube players with a preview image', 'total-seo' ), __( 'The video loads only when the visitor presses play, saving about 0.5 MB per video.', 'total-seo' ) );

			echo '<h3>CSS</h3>';
			$this->cb( 'speed_auto_css', __( 'Automatic used CSS per page type', 'total-seo' ), __( 'Reads one example page of each type (home, posts, pages, categories, shop…), keeps the CSS rules that page can use, prints them inline and loads your full stylesheets afterwards without blocking. Rebuilt automatically when you change theme or plugins.', 'total-seo' ) );
			$idx = \TotalSEO\Modules\Speed\UsedCss::index();
			if ( ! empty( $s['speed_auto_css'] ) ) {
				if ( $idx ) {
					echo '<ul style="margin:0 0 8px 24px;list-style:disc">';
					foreach ( $idx as $k => $row ) {
						/* translators: 1: page type, 2: size in KB, 3: original size in KB */
						echo '<li>' . esc_html( sprintf( __( '%1$s: %2$s KB (from %3$s KB)', 'total-seo' ), $k, number_format_i18n( $row['bytes'] / 1024, 1 ), number_format_i18n( $row['from'] / 1024, 1 ) ) ) . '</li>';
					}
					echo '</ul>';
				}
				echo '<p style="margin-left:24px">' . \TotalSEO\Admin\Runner::button( 'ucss', __( 'Generate now', 'total-seo' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			$this->area( 'speed_ucss_safelist', __( 'Class names to always keep', 'total-seo' ), __( 'One per line; * is a wildcard. Useful for classes your scripts add after the page loads. Common ones (is-*, active, open, show…) are already kept.', 'total-seo' ) );
			$this->cb( 'speed_min_css', __( 'Minify CSS files', 'total-seo' ), __( 'Creates a smaller copy of each local stylesheet (comments and spaces removed). Files that are already minified or use @import are skipped.', 'total-seo' ) );
			$this->area( 'speed_min_exclude', __( 'Stylesheets not to minify', 'total-seo' ), __( 'One part of the file address per line, for example /plugins/my-plugin/', 'total-seo' ) );
			$this->cb( 'speed_css_async', __( 'Load stylesheets without blocking rendering', 'total-seo' ), __( 'Needs the critical CSS below: that CSS is printed inline and the rest of the styles load afterwards. Without it, nothing changes. Wrong critical CSS makes the page flash while loading, so check it on mobile and desktop.', 'total-seo' ) );
			$this->area( 'speed_critical_css', __( 'Critical CSS', 'total-seo' ), __( 'The styles needed to show the top of your pages. Generate them with a free tool (for example a critical CSS generator) and paste the result here, without style tags.', 'total-seo' ) );
			echo '<p><label>' . esc_html__( 'Stylesheet handles to keep loading normally (comma separated)', 'total-seo' ) . '<br /><input type="text" class="large-text" name="speed_css_async_exclude" value="' . esc_attr( $s['speed_css_async_exclude'] ) . '" /></label></p>';

			echo '<h3>' . esc_html__( 'Connections and fonts', 'total-seo' ) . '</h3>';
			$this->area( 'speed_preconnect', __( 'Preconnect to these origins', 'total-seo' ), __( 'One full URL per line, for domains your page uses early (fonts, CDN). Example: https://fonts.gstatic.com', 'total-seo' ) );
			$this->area( 'speed_dns', __( 'DNS prefetch these origins', 'total-seo' ), __( 'A lighter hint for domains used later (analytics, ads).', 'total-seo' ) );
			$this->cb( 'speed_fonts_local', __( 'Host Google Fonts on your own server', 'total-seo' ), __( 'Downloads the fonts once and serves them from your site: faster, no request to Google (better for GDPR) and text shows right away. If a download fails, the original link is kept.', 'total-seo' ) );
			$this->area( 'speed_fonts', __( 'Preload these font files', 'total-seo' ), __( 'One full URL per line, of .woff2 files used above the fold. Avoids a flash of unstyled text.', 'total-seo' ) );

			echo '<h3>' . esc_html__( 'WordPress clean-up', 'total-seo' ) . '</h3>';
			$this->cb( 'speed_head', __( 'Remove useless tags from the head', 'total-seo' ), __( 'Generator, RSD, Windows Live Writer, shortlink and extra feed links.', 'total-seo' ) );
			$this->cb( 'speed_emoji', __( 'Remove the emoji script and styles', 'total-seo' ) );
			$this->cb( 'speed_embeds', __( 'Remove the embed script (wp-embed)', 'total-seo' ), __( 'Other sites will no longer be able to embed your posts as cards.', 'total-seo' ) );
			$this->cb( 'speed_migrate', __( 'Remove jQuery Migrate', 'total-seo' ), __( 'Only safe if your theme and plugins do not use very old jQuery code.', 'total-seo' ) );
			$this->cb( 'speed_dashicons', __( 'Do not load Dashicons for visitors', 'total-seo' ), __( 'Some themes and plugins use these icons on the site: check it after enabling.', 'total-seo' ) );
			$this->cb( 'speed_ver', __( 'Remove version numbers from CSS and JS addresses', 'total-seo' ), __( 'Lets some proxies cache them, but browsers will not refresh a file after an update until its cache expires.', 'total-seo' ) );
			echo '<p><label>' . esc_html__( 'Heartbeat', 'total-seo' ) . ' <select name="speed_heartbeat">';
			foreach ( array( 'default' => __( 'WordPress default', 'total-seo' ), '60' => __( 'Every 60 seconds', 'total-seo' ), 'off' => __( 'Off on the public site', 'total-seo' ) ) as $v => $l ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['speed_heartbeat'], $v, false ), esc_html( $l ) );
			}
			echo '</select></label></p>';

			echo '<h3>CDN</h3><p><label>' . esc_html__( 'CDN address', 'total-seo' ) . '<br /><input type="url" class="regular-text" name="speed_cdn" value="' . esc_attr( $s['speed_cdn'] ) . '" placeholder="https://cdn.example.com" /></label><br /><span class="description">' . esc_html__( 'Files under wp-content and wp-includes are loaded from this address. Leave empty if you do not use a CDN.', 'total-seo' ) . '</span></p>';
		}
		submit_button();
		echo '</form>';
	}
}
