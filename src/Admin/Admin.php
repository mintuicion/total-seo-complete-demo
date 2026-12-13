<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Redirects\Redirects;
use TotalSEO\Modules\Robots\Robots;
use TotalSEO\Modules\Sitemap\Sitemap;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen (tabs) and its form handlers. Assets load only on this screen.
 */
final class Admin {

	private const SLUG       = 'total-seo';
	private const SEPARATORS = array( '-', '–', '—', '|', '·', '•', '»', '~' );

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tseo_save', array( $this, 'save' ) );
		add_action( 'admin_post_tseo_redirect_add', array( $this, 'redirect_add' ) );
		add_action( 'admin_post_tseo_row', array( $this, 'row_action' ) );
		add_action( 'admin_post_tseo_htaccess', array( $this, 'htaccess_action' ) );
		( new GooglePage() )->register();
		( new Runner() )->register();
		( new SettingsIO() )->register();
		( new Panel() )->register();
		( new AutopilotPage() )->register();
		do_action( 'tseo_admin_register' ); // Installed add-ons register their own screens and handlers here.
		add_action( 'admin_post_tseo_ai_test', array( $this, 'ai_test' ) );
		add_action( 'admin_post_tseo_import_extra', array( $this, 'import_extra' ) );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
	}

	public function menu(): void {
		add_menu_page( 'Total SEO', 'Total SEO', 'manage_options', self::SLUG, array( $this, 'render' ), 'dashicons-chart-area', 80 );
	}

	public function assets( string $hook ): void {
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'total-seo-admin', TSEO_URL . 'assets/css/admin.css', array(), TSEO_VERSION );
			wp_enqueue_media();
			wp_enqueue_script( 'total-seo-runner', TSEO_URL . 'assets/js/runner.js', array(), TSEO_VERSION, true );
			wp_localize_script( 'total-seo-runner', 'TSEORun', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'tseo_run' ), 'working' => __( 'Working…', 'total-seo' ) ) );
		}
	}

	public function maybe_flush(): void {
		if ( get_option( 'total_seo_needs_flush' ) ) {
			delete_option( 'total_seo_needs_flush' );
			flush_rewrite_rules( false );
		}
	}

	/* ------------------------------------------------------------------ Tabs */

	private function tabs(): array {
		$tabs = array(
			'general' => __( 'General', 'total-seo' ),
			'checklist' => __( 'SEO checklist', 'total-seo' ),
			'content' => __( 'Content types', 'total-seo' ),
			'social'  => __( 'Social', 'total-seo' ),
			'files'   => __( 'Sitemap & robots', 'total-seo' ),
		);
		if ( Settings::module_enabled( 'schema' ) ) {
			$tabs['schema'] = __( 'Schema', 'total-seo' );
		}
		if ( Settings::module_enabled( 'llms' ) ) {
			$tabs['llms'] = 'llms.txt';
		}
		if ( Settings::module_enabled( 'audit' ) ) {
			$tabs['audit'] = __( 'Audit', 'total-seo' );
		}
		if ( Settings::module_enabled( 'images' ) ) {
			$tabs['images'] = __( 'Images', 'total-seo' );
		}
		if ( Settings::module_enabled( 'ai' ) || Settings::module_enabled( 'autopilot' ) ) {
			$tabs['ai'] = 'AI';
		}
		if ( Settings::module_enabled( 'autopilot' ) ) {
			$tabs['autopilot'] = __( 'AI autopilot', 'total-seo' );
		}
		if ( Settings::module_enabled( 'google' ) ) {
			$tabs['google'] = 'Google';
		}
		if ( Settings::module_enabled( 'links' ) ) {
			$tabs['links'] = __( 'Links', 'total-seo' );
		}
		$tabs = (array) apply_filters( 'tseo_tabs', $tabs ); // Screens of the installed add-ons.
		$tabs = array_merge( $tabs, Panel::visible() );
		$tabs['htaccess'] = '.htaccess';
		if ( Settings::module_enabled( 'importer' ) ) {
			$tabs['import'] = __( 'Import', 'total-seo' );
		}
		if ( Settings::module_enabled( 'redirects' ) ) {
			$tabs['redirects'] = __( 'Redirects', 'total-seo' );
			$tabs['404']       = __( '404 log', 'total-seo' );
		}
		$tabs['help'] = __( 'Help', 'total-seo' );
		return $tabs;
	}

	private function url( string $tab, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = $this->tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'general';

		echo '<div class="wrap tseo-wrap"><h1>Total SEO</h1>';
		$this->notices();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( $this->url( $key ) ), $key === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav><div style="margin-top:16px">';
		$method = 'tab_' . $tab;
		if ( method_exists( $this, $method ) ) {
			$this->$method();
		} elseif ( has_action( 'tseo_render_tab_' . $tab ) ) {
			do_action( 'tseo_render_tab_' . $tab ); // A screen supplied by an add-on.
		} else {
			Panel::render( $tab );
		}
		echo '</div></div>';
	}

	/** Warns when another SEO plugin prints its own tags: both together duplicate titles, descriptions and schema. */
	private function other_seo_notice(): void {
		$names = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$names[] = 'Yoast SEO';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$names[] = 'Rank Math';
		}
		if ( defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEOP_VERSION' ) ) {
			$names[] = 'All in One SEO';
		}
		if ( $names ) {
			/* translators: %s: plugin names */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Another SEO plugin is active (%s). Import its data in the Import tab, then deactivate it, or the page will have duplicate titles, descriptions and structured data.', 'total-seo' ), implode( ', ', $names ) ) ) . '</p></div>';
		}
	}

	private function notices(): void {
		$this->other_seo_notice();
		$msg = isset( $_GET['tseo_msg'] ) ? sanitize_key( wp_unslash( $_GET['tseo_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$map = array(
			'saved'   => array( 'success', __( 'Settings saved.', 'total-seo' ) ),
			'added'   => array( 'success', __( 'Redirect added.', 'total-seo' ) ),
			'deleted' => array( 'success', __( 'Deleted.', 'total-seo' ) ),
			'htok'    => array( 'success', __( 'The .htaccess file was updated and the site responds correctly.', 'total-seo' ) ),
		);
		$map = (array) apply_filters( 'tseo_notices', $map );
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
		$info = get_transient( 'tseo_info_' . get_current_user_id() );
		if ( $info ) {
			delete_transient( 'tseo_info_' . get_current_user_id() );
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $info ) );
		}
		$err = get_transient( 'tseo_error_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'tseo_error_' . get_current_user_id() );
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $err ) );
		}
	}

	/* ----------------------------------------------------------- Form helpers */

	private function form_open( string $tab ): void {
		Ui::form_open( $tab );
	}

	private function form_close(): void {
		Ui::form_close();
	}

	private function checkbox( string $name, bool $checked, string $label, string $value = '1' ): void {
		Ui::checkbox( $name, $checked, $label, $value );
	}

	private function text( string $name, string $value, string $class = 'large-text' ): void {
		Ui::text( $name, $value, $class );
	}

	/** @return array<string,string> slug => label */
	private function post_type_choices(): array {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' !== $pt->name ) {
				$out[ $pt->name ] = $pt->labels->name;
			}
		}
		return $out;
	}

	/** @return array<string,string> */
	private function taxonomy_choices(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( 'post_format' !== $tax->name ) {
				$out[ $tax->name ] = $tax->labels->name;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Tabs */

	/** Module key => label for the General tab: the core's plus those of the installed add-ons. */
	public static function module_names(): array {
		$names = array(
			'meta'      => __( 'Meta tags (title, description, canonical, robots, Open Graph, Twitter)', 'total-seo' ),
			'metabox'   => __( 'Editor panel with SEO and readability analysis', 'total-seo' ),
			'sitemap'   => __( 'XML sitemap', 'total-seo' ),
			'robots'    => __( 'robots.txt', 'total-seo' ),
			'redirects' => __( 'Redirects and 404 log', 'total-seo' ),
			'llms'      => __( 'llms.txt for AI assistants', 'total-seo' ),
			'schema'    => __( 'Structured data (schema.org)', 'total-seo' ),
			'woo'       => __( 'WooCommerce (only active when WooCommerce is installed)', 'total-seo' ),
			'images'    => __( 'Image alt text, title and caption', 'total-seo' ),
			'indexnow'  => __( 'IndexNow (notify search engines of changes)', 'total-seo' ),
			'importer'  => __( 'Import from Yoast SEO, Rank Math and All in One SEO', 'total-seo' ),
			'ai'        => __( 'AI assistant (optional, uses your own API key)', 'total-seo' ),
			'autopilot' => __( 'AI autopilot: fills SEO fields and writes blog posts from a topic queue', 'total-seo' ),
			'links'     => __( 'Broken link checker', 'total-seo' ),
			'breadcrumbs' => __( 'Breadcrumbs: [tseo_breadcrumbs] shortcode and template function', 'total-seo' ),
			'hreflang'  => __( 'hreflang for translations outside Polylang and WPML', 'total-seo' ),
			'audit'     => __( 'Site audit with score (runs only when you press the button)', 'total-seo' ),
			'contenttools' => __( 'Content tools: table of contents, related posts, share buttons, reading time, FAQ', 'total-seo' ),
			'google'    => __( 'Google: PageSpeed, Core Web Vitals, Search Console and GA4 (read-only)', 'total-seo' ),
		);

		return (array) apply_filters( 'tseo_module_names', $names );
	}

	private function tab_general(): void {
		$s = Settings::all();
		$this->form_open( 'general' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th>' . esc_html__( 'Modules', 'total-seo' ) . '</th><td>';
		foreach ( self::module_names() as $key => $label ) {
			$this->checkbox( "modules[$key]", ! empty( $s['modules'][ $key ] ), $label );
		}
		echo '<p class="description">' . esc_html__( 'A disabled module loads no code at all.', 'total-seo' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Title separator', 'total-seo' ) . '</th><td><select name="separator">';
		foreach ( self::SEPARATORS as $sep ) {
			printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $sep ), selected( $s['separator'], $sep, false ) );
		}
		echo '</select></td></tr>';

		$rows = array(
			'title_template' => __( 'Title template (content)', 'total-seo' ),
			'title_home'     => __( 'Title template (home page)', 'total-seo' ),
			'title_archive'  => __( 'Title template (categories, tags, taxonomies)', 'total-seo' ),
			'desc_template'  => __( 'Default meta description', 'total-seo' ),
		);
		foreach ( $rows as $key => $label ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>';
			$this->text( $key, (string) $s[ $key ] );
			echo '</td></tr>';
		}
		echo '<tr><th></th><td><p class="description">' . esc_html__( 'Variables: %%title%%, %%sitename%%, %%tagline%%, %%sep%%, %%excerpt%%, %%category%%, %%date%%, %%author%%, %%term%%.', 'total-seo' ) . '</p></td></tr>';

		echo '<tr><th>' . esc_html__( 'Uninstall', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'delete_on_uninstall', ! empty( $s['delete_on_uninstall'] ), __( 'Delete all plugin data when the plugin is deleted', 'total-seo' ) );
		echo '</td></tr></table>';
		$this->form_close();
	}

	private function tab_content(): void {
		$s = Settings::all();
		$this->form_open( 'content' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Do not index these content types', 'total-seo' ) . '</th><td>';
		foreach ( $this->post_type_choices() as $slug => $label ) {
			$this->checkbox( 'noindex_post_types[]', in_array( $slug, (array) $s['noindex_post_types'], true ), $label, $slug );
		}
		echo '<p class="description">' . esc_html__( 'You can override this for each item in the editor panel.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Do not index these taxonomies', 'total-seo' ) . '</th><td>';
		foreach ( $this->taxonomy_choices() as $slug => $label ) {
			$this->checkbox( 'noindex_taxonomies[]', in_array( $slug, (array) $s['noindex_taxonomies'], true ), $label, $slug );
		}
		echo '</td></tr><tr><th>' . esc_html__( 'Other archives', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'noindex_author', ! empty( $s['noindex_author'] ), __( 'Author archives', 'total-seo' ) );
		$this->checkbox( 'noindex_date', ! empty( $s['noindex_date'] ), __( 'Date archives', 'total-seo' ) );
		$this->checkbox( 'noindex_search', ! empty( $s['noindex_search'] ), __( 'Search results', 'total-seo' ) );
		echo '</td></tr>';
		if ( Settings::module_enabled( 'breadcrumbs' ) ) {
			echo '<tr><th>' . esc_html__( 'Breadcrumbs', 'total-seo' ) . '</th><td>';
			$this->text( 'breadcrumbs_sep', (string) $s['breadcrumbs_sep'], 'small-text' );
			echo ' <span class="description">' . esc_html__( 'Separator. Add [tseo_breadcrumbs] to a page, or echo tseo_breadcrumbs(); to your theme.', 'total-seo' ) . '</span></td></tr>';
		}
		if ( Settings::module_enabled( 'hreflang' ) ) {
			echo '<tr><th>' . esc_html__( 'Language versions (hreflang)', 'total-seo' ) . '</th><td>';
			if ( \TotalSEO\Modules\Hreflang\Hreflang::other_plugin() ) {
				echo '<p>' . esc_html__( 'A multilingual plugin is active and already prints the hreflang tags, so this module stays silent.', 'total-seo' ) . '</p>';
			} else {
				echo '<p><label>' . esc_html__( 'Language of this site', 'total-seo' ) . ' ';
				$this->text( 'hreflang_lang', (string) $s['hreflang_lang'], 'small-text' );
				echo '</label> <span class="description">' . esc_html__( 'For example es-ES. Set the translated pages in the "language versions" box of each page.', 'total-seo' ) . '</span></p>';
				echo '<p><label>' . esc_html__( 'Home page versions', 'total-seo' ) . '<br /><textarea name="hreflang_home" rows="3" class="large-text code" placeholder="en-GB https://example.com/en/">' . esc_textarea( (string) $s['hreflang_home'] ) . '</textarea></label></p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		$this->form_close();
	}

	private function tab_social(): void {
		$s = Settings::all();
		$this->form_open( 'social' );
		echo '<table class="form-table" role="presentation"><tr><th>Open Graph</th><td>';
		$this->checkbox( 'og_enabled', ! empty( $s['og_enabled'] ), __( 'Output Open Graph and Twitter Card tags', 'total-seo' ) );
		echo '</td></tr><tr><th>' . esc_html__( 'Twitter card type', 'total-seo' ) . '</th><td><select name="twitter_card">';
		foreach ( array( 'summary_large_image' => __( 'Summary with large image', 'total-seo' ), 'summary' => __( 'Summary', 'total-seo' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['twitter_card'], $v, false ), esc_html( $l ) );
		}
		echo '</select></td></tr><tr><th>' . esc_html__( 'Twitter / X username', 'total-seo' ) . '</th><td>';
		$this->text( 'twitter_site', (string) $s['twitter_site'], 'regular-text' );
		echo '</td></tr><tr><th>' . esc_html__( 'Default social image', 'total-seo' ) . '</th><td>';
		printf( '<input type="url" class="large-text" id="tseo_default_og" name="default_og_image" value="%s" />', esc_attr( (string) $s['default_og_image'] ) );
		echo '<p><button type="button" class="button" id="tseo-pick-default">' . esc_html__( 'Select image', 'total-seo' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Used when a page has no social image and no featured image. Recommended size: 1200×630 px.', 'total-seo' ) . '</p></td></tr></table>';
		?>
		<script>
		document.getElementById('tseo-pick-default').addEventListener('click', function () {
			var f = wp.media({ multiple: false, library: { type: 'image' } });
			f.on('select', function () { document.getElementById('tseo_default_og').value = f.state().get('selection').first().toJSON().url; });
			f.open();
		});
		</script>
		<?php
		$this->form_close();
	}

	private function tab_files(): void {
		$s = Settings::all();

		echo '<div class="tseo-cards">';
		if ( Settings::module_enabled( 'sitemap' ) ) {
			echo '<div class="tseo-card"><h3>sitemap.xml</h3><p><a href="' . esc_url( home_url( '/sitemap.xml' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/sitemap.xml' ) ) . '</a></p><p class="description">' . esc_html__( 'Updated automatically when you publish, edit or delete content.', 'total-seo' ) . '</p></div>';
		}
		if ( Settings::module_enabled( 'robots' ) ) {
			echo '<div class="tseo-card"><h3>robots.txt</h3><p><a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/robots.txt' ) ) . '</a></p><p class="description">' . esc_html__( 'Virtual file, generated on request from these settings.', 'total-seo' ) . '</p></div>';
		}
		if ( Settings::module_enabled( 'indexnow' ) ) {
			echo '<div class="tseo-card"><h3>IndexNow</h3><p><a href="' . esc_url( \TotalSEO\Modules\IndexNow\IndexNow::key_url() ) . '" target="_blank" rel="noopener">' . esc_html( \TotalSEO\Modules\IndexNow\IndexNow::key_url() ) . '</a></p><p class="description">' . esc_html__( 'Key file. Changed URLs are sent to search engines automatically when you publish, update or remove content.', 'total-seo' ) . '</p></div>';
		}
		echo '</div>';

		if ( Settings::module_enabled( 'robots' ) && Robots::physical_file_exists() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'A physical robots.txt file exists in your site root and overrides the virtual one. Delete it to use these settings.', 'total-seo' ) . '</p></div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Search engines are discouraged from indexing this site (Settings → Reading).', 'total-seo' ) . '</p></div>';
		}

		$this->form_open( 'files' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Post types in the sitemap', 'total-seo' ) . '</th><td>';
		foreach ( $this->post_type_choices() as $slug => $label ) {
			$this->checkbox( 'sitemap_post_types[]', in_array( $slug, (array) $s['sitemap_post_types'], true ), $label, $slug );
		}
		echo '<p class="description">' . esc_html__( 'Leave all unchecked to include every public type (except those set to noindex).', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Taxonomies in the sitemap', 'total-seo' ) . '</th><td>';
		foreach ( $this->taxonomy_choices() as $slug => $label ) {
			$this->checkbox( 'sitemap_taxonomies[]', in_array( $slug, (array) $s['sitemap_taxonomies'], true ), $label, $slug );
		}
		echo '</td></tr><tr><th>' . esc_html__( 'URLs per sitemap', 'total-seo' ) . '</th><td>';
		printf( '<input type="number" min="100" max="2000" step="100" name="sitemap_per_page" value="%d" />', (int) $s['sitemap_per_page'] );
		echo '</td></tr><tr><th>' . esc_html__( 'Block AI crawlers', 'total-seo' ) . '</th><td>';
		foreach ( Robots::ai_bots() as $agent => $label ) {
			$this->checkbox( 'robots_block_ai[]', in_array( $agent, (array) $s['robots_block_ai'], true ), $label, $agent );
		}
		echo '<p class="description">' . esc_html__( 'Adds a "Disallow: /" group for each checked crawler. Well-behaved bots respect it; it is not a security measure.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Extra robots.txt rules', 'total-seo' ) . '</th><td>';
		printf( '<textarea class="large-text code" rows="6" name="robots_custom">%s</textarea>', esc_textarea( (string) $s['robots_custom'] ) );
		echo '</td></tr></table>';
		$this->form_close();
	}

	private function tab_redirects(): void {
		$s      = Settings::all();
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$source = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		echo '<h2>' . esc_html__( 'Add redirect', 'total-seo' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
		echo '<input type="hidden" name="action" value="tseo_redirect_add" />';
		wp_nonce_field( 'tseo_redirect_add' );
		printf( '<input type="text" name="source" placeholder="%s" value="%s" size="32" required />', esc_attr__( '/old-url/', 'total-seo' ), esc_attr( $source ) );
		printf( '<input type="text" name="target" placeholder="%s" size="32" />', esc_attr__( '/new-url/ or https://…', 'total-seo' ) );
		echo '<select name="type">';
		foreach ( Redirects::TYPES as $t ) {
			printf( '<option value="%1$d">%1$d</option>', (int) $t );
		}
		echo '</select><label><input type="checkbox" name="regex" value="1" /> ' . esc_html__( 'Regular expression', 'total-seo' ) . '</label>';
		submit_button( __( 'Add', 'total-seo' ), 'primary', 'submit', false );
		echo '</form><p class="description">' . esc_html__( 'Regular expressions can use groups in the target, e.g. source ^/blog/(.*)$ and target /news/$1. A 410 code needs no target.', 'total-seo' ) . '</p>';

		$data = Redirects::list( $paged, $search );
		echo '<h2>' . esc_html__( 'Redirects', 'total-seo' ) . '</h2>';
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><input type="hidden" name="tab" value="redirects" />';
		printf( '<input type="search" name="s" value="%s" /> ', esc_attr( $search ) );
		submit_button( __( 'Search', 'total-seo' ), 'secondary', '', false );
		echo '</form>';

		echo '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>' . esc_html__( 'Source', 'total-seo' ) . '</th><th>' . esc_html__( 'Target', 'total-seo' ) . '</th><th>' . esc_html__( 'Code', 'total-seo' ) . '</th><th>' . esc_html__( 'Hits', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $data['rows'] ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No redirects yet.', 'total-seo' ) . '</td></tr>';
		}
		foreach ( $data['rows'] as $r ) {
			$off = ! $r->active;
			printf(
				'<tr%s><td><code>%s</code>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%s | %s</td></tr>',
				$off ? ' style="opacity:.55"' : '',
				esc_html( $r->source ),
				$r->is_regex ? ' <em>regex</em>' : '',
				esc_html( $r->target ),
				(int) $r->type,
				(int) $r->hits,
				'<a href="' . esc_url( $this->row_url( 'toggle', (int) $r->id ) ) . '">' . esc_html( $off ? __( 'Enable', 'total-seo' ) : __( 'Disable', 'total-seo' ) ) . '</a>',
				'<a href="' . esc_url( $this->row_url( 'delete', (int) $r->id ) ) . '">' . esc_html__( 'Delete', 'total-seo' ) . '</a>'
			);
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $data['total'] / 20 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', $this->url( 'redirects', array( 's' => $search ) ) ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) ) . '</div></div>';
		}

		echo '<h2>' . esc_html__( 'Options', 'total-seo' ) . '</h2>';
		$this->form_open( 'redirects' );
		$this->checkbox( 'redirect_on_slug', ! empty( $s['redirect_on_slug'] ), __( 'Create a 301 redirect automatically when the URL of published content changes', 'total-seo' ) );
		$this->checkbox( 'log_404', ! empty( $s['log_404'] ), __( 'Log 404 errors (kept for 90 days)', 'total-seo' ) );
		$this->form_close();
	}

	private function tab_404(): void {
		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$data  = Redirects::list_404( $paged );

		echo '<p><a class="button" href="' . esc_url( $this->row_url( 'clear404', 0 ) ) . '">' . esc_html__( 'Clear log', 'total-seo' ) . '</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>URL</th><th>' . esc_html__( 'Hits', 'total-seo' ) . '</th><th>' . esc_html__( 'Last seen (UTC)', 'total-seo' ) . '</th><th>' . esc_html__( 'Referrer', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $data['rows'] ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No 404 errors logged.', 'total-seo' ) . '</td></tr>';
		}
		foreach ( $data['rows'] as $r ) {
			printf(
				'<tr><td><code>%s</code></td><td>%d</td><td>%s</td><td>%s</td><td><a href="%s">%s</a> | <a href="%s">%s</a></td></tr>',
				esc_html( $r->url ),
				(int) $r->hits,
				esc_html( $r->last_hit ),
				esc_html( (string) $r->referrer ),
				esc_url( $this->url( 'redirects', array( 'source' => $r->url ) ) ),
				esc_html__( 'Redirect', 'total-seo' ),
				esc_url( $this->row_url( 'del404', (int) $r->id ) ),
				esc_html__( 'Delete', 'total-seo' )
			);
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $data['total'] / 25 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', $this->url( '404' ) ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) ) . '</div></div>';
		}
	}

	/** @return array<string,int> Every schema.org type name (from the bundled vocabulary) as keys. */
	private function schema_types(): array {
		static $types = null;
		if ( null === $types ) {
			$file  = TSEO_DIR . 'data/schema-vocab.json';
			$data  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$types = is_array( $data ) && ! empty( $data['t'] ) ? array_fill_keys( array_keys( $data['t'] ), 1 ) : array();
		}
		return $types;
	}

	private function tab_links(): void {
		echo '<p>' . esc_html__( 'Reads your published content and checks every link, in small steps, only while you keep this page open. Links that block automatic checks (error 401, 403, 429) are not reported.', 'total-seo' ) . '</p><p>' . Runner::button( 'links', __( 'Scan links', 'total-seo' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_save" /><input type="hidden" name="tab" value="links" />';
		wp_nonce_field( 'tseo_save' );
		echo '<p><label><strong>' . esc_html__( 'Ignore links containing', 'total-seo' ) . '</strong><br /><textarea name="links_ignore" rows="3" class="large-text code">' . esc_textarea( (string) Settings::get( 'links_ignore' ) ) . '</textarea></label><span class="description">' . esc_html__( 'One part of an address per line, for example facebook.com', 'total-seo' ) . '</span></p>';
		submit_button();
		echo '</form>';
		$list = \TotalSEO\Modules\Links\Links::broken();
		echo '<h2>' . esc_html__( 'Broken links', 'total-seo' ) . '</h2>';
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'No broken links found yet.', 'total-seo' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Link', 'total-seo' ) . '</th><th>' . esc_html__( 'Problem', 'total-seo' ) . '</th><th>' . esc_html__( 'Found in', 'total-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $list as $b ) {
			$edit = get_edit_post_link( (int) $b['post'], 'raw' );
			echo '<tr><td style="word-break:break-all"><a href="' . esc_url( $b['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $b['url'] ) . '</a></td><td>' . esc_html( $b['code'] ? (string) $b['code'] : ( '' !== $b['msg'] ? $b['msg'] : __( 'No answer', 'total-seo' ) ) ) . '</td><td>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( get_the_title( (int) $b['post'] ) ?: (string) $b['post'] ) . '</a>' : '—' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function tab_checklist(): void {
		( new ChecklistPage( $this->tabs() ) )->render();
	}

	private function tab_audit(): void {
		( new AuditPage() )->render();
	}

	private function tab_google(): void {
		( new GooglePage() )->render();
	}

	private function tab_autopilot(): void {
		AutopilotPage::render();
	}

	private function tab_ai(): void {
		$s = Settings::all();
		echo '<p>' . esc_html__( 'Optional. When on, a "Write with AI" button appears next to the SEO title, meta description and focus keyword in the editor. Only the text of the page you are editing is sent, and only when you click. Without a key the plugin keeps working with automatic defaults.', 'total-seo' ) . '</p>';
		$this->form_open( 'ai' );
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Provider', 'total-seo' ) . '</th><td><select name="ai_provider">';
		foreach ( \TotalSEO\Modules\AI\Client::PROVIDERS as $k => $p ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $s['ai_provider'], $k, false ), esc_html( $p[0] ) );
		}
		echo '</select></td></tr><tr><th>' . esc_html__( 'API key', 'total-seo' ) . '</th><td>';
		$has = '' !== (string) $s['ai_key'];
		printf( '<input type="password" name="ai_key" value="" autocomplete="new-password" class="regular-text" placeholder="%s" />', esc_attr( $has ? __( 'Saved (leave empty to keep it)', 'total-seo' ) : '' ) );
		echo '<p class="description">' . esc_html__( 'Stored encrypted in the database and never shown again. Create it in your provider account; the provider bills you directly. Use a key with a spending limit.', 'total-seo' ) . '</p>';
		if ( $has ) {
			echo '<label><input type="checkbox" name="ai_key_clear" value="1" /> ' . esc_html__( 'Delete the saved key', 'total-seo' ) . '</label>';
		}
		echo '</td></tr><tr><th>' . esc_html__( 'Model', 'total-seo' ) . '</th><td>';
		printf( '<input type="text" name="ai_model" value="%s" class="regular-text" />', esc_attr( $s['ai_model'] ) );
		echo '<p class="description">' . esc_html__( 'Leave empty for the suggested model of the provider. Model names change over time: if you get an error, check the current name in your provider documentation.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Endpoint (OpenAI-compatible only)', 'total-seo' ) . '</th><td>';
		printf( '<input type="url" name="ai_endpoint" value="%s" class="regular-text" placeholder="https://api.example.com/v1" />', esc_attr( $s['ai_endpoint'] ) );
		echo '<p class="description">' . esc_html__( 'Base URL that serves /chat/completions, for example a local Ollama (http://localhost:11434/v1) or Azure/OpenRouter/Groq.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Images', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'ai_vision', ! empty( $s['ai_vision'] ), __( 'Send the image to the provider so it can describe it', 'total-seo' ) );
		echo '<p class="description">' . esc_html__( 'Gives much better alt text, but the (reduced) image leaves your server. Only used when AI alt text is enabled in the Images tab. Your model must support images.', 'total-seo' ) . '</p></td></tr><tr><th>' . esc_html__( 'Output language', 'total-seo' ) . '</th><td>';
		printf( '<input type="text" name="ai_lang" value="%s" class="regular-text" />', esc_attr( $s['ai_lang'] ) );
		echo '<p class="description">' . esc_html__( '"auto" writes in the language of the content. Or type a language, for example Spanish.', 'total-seo' ) . '</p></td></tr></table>';
		$this->form_close();
		if ( \TotalSEO\Modules\AI\Client::ready() ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=tseo_ai_test' ), 'tseo_ai_test' );
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Test connection', 'total-seo' ) . '</a></p>';
		}
		AiGuide::render();
	}

	public function ai_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_ai_test' );
		$r = \TotalSEO\Modules\AI\Client::generate( 'Reply with one word.', 'Say OK.', 10 );
		if ( is_wp_error( $r ) ) {
			set_transient( 'tseo_error_' . get_current_user_id(), $r->get_error_message(), 60 );
		} else {
			set_transient( 'tseo_info_' . get_current_user_id(), __( 'Connection works.', 'total-seo' ), 60 );
		}
		$this->back( 'ai', '' );
	}

	private function tab_images(): void {
		$s       = Settings::all();
		$missing = \TotalSEO\Modules\Images\Images::missing_alt_count();

		$this->form_open( 'images' );
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'On upload', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'images_auto', ! empty( $s['images_auto'] ), __( 'Fill in the fields below automatically when an image is uploaded', 'total-seo' ) );
		if ( Settings::module_enabled( 'ai' ) ) {
			$this->checkbox( 'images_ai', ! empty( $s['images_ai'] ), __( 'Write the alt text with AI (falls back to the free text if the AI fails)', 'total-seo' ) );
		}
		echo '</td></tr><tr><th>' . esc_html__( 'Text is based on', 'total-seo' ) . '</th><td><select name="images_source">';
		foreach ( array( 'both' => __( 'Post title and file name', 'total-seo' ), 'parent' => __( 'Title of the post the image is in', 'total-seo' ), 'filename' => __( 'File name', 'total-seo' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['images_source'], $v, false ), esc_html( $l ) );
		}
		echo '</select><p class="description">' . esc_html__( 'Generated on your server, with no external service. Camera-style file names (IMG_1234) are ignored.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Fields to fill', 'total-seo' ) . '</th><td>';
		foreach ( array( 'alt' => __( 'Alt text', 'total-seo' ), 'title' => __( 'Title', 'total-seo' ), 'caption' => __( 'Caption', 'total-seo' ), 'description' => __( 'Description', 'total-seo' ) ) as $k => $l ) {
			$this->checkbox( "images_fields[$k]", ! empty( $s['images_fields'][ $k ] ), $l );
		}
		echo '<p class="description">' . esc_html__( 'Only empty fields are filled; what you wrote is never replaced.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Front end', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'images_runtime_alt', ! empty( $s['images_runtime_alt'] ), __( 'Show a generated alt text for images that have none (nothing is saved)', 'total-seo' ) );
		echo '</td></tr></table>';
		$this->form_close();

		echo '<h2>' . esc_html__( 'Existing images', 'total-seo' ) . '</h2>';
		/* translators: %d: number of images */
		echo '<p>' . esc_html( sprintf( _n( '%d image has no alt text.', '%d images have no alt text.', $missing, 'total-seo' ), $missing ) ) . '</p>';
		if ( $missing ) {
			echo '<p>' . Runner::button( 'images', __( 'Fill missing alt texts', 'total-seo' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	private function tab_import(): void {
		echo '<p>' . esc_html__( 'Copies titles, descriptions, focus keywords, social data, canonical and robots settings into Total SEO. Existing Total SEO values are never overwritten and nothing is deleted from the other plugin, so you can run it safely and deactivate the other plugin afterwards.', 'total-seo' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:600px"><thead><tr><th>' . esc_html__( 'Source', 'total-seo' ) . '</th><th>' . esc_html__( 'Posts with data', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( \TotalSEO\Modules\Importer\Importer::SOURCES as $key => $label ) {
			$n   = \TotalSEO\Modules\Importer\Importer::count( $key );
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . (int) $n . '</td><td>';
			echo $n ? Runner::button( 'import', __( 'Import', 'total-seo' ), array( 'source' => $key ) ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Variables with no equivalent are removed from imported titles and descriptions.', 'total-seo' ) . '</p>';

		echo '<h3>' . esc_html__( 'Redirects and global settings', 'total-seo' ) . '</h3><p>' . esc_html__( 'Redirects that already exist here are skipped. Title separator and templates are imported only if you have not changed them in Total SEO. Yoast redirects need Yoast Premium.', 'total-seo' ) . '</p><table class="widefat striped" style="max-width:600px"><thead><tr><th>' . esc_html__( 'Source', 'total-seo' ) . '</th><th>' . esc_html__( 'Redirects found', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( \TotalSEO\Modules\Importer\Importer::SOURCES as $key => $label ) {
			$n = \TotalSEO\Modules\Importer\Importer::redirects_count( $key );
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . (int) $n . '</td><td>';
			foreach ( array( 'redirects' => __( 'Import redirects', 'total-seo' ), 'settings' => __( 'Import settings', 'total-seo' ) ) as $what => $btn ) {
				if ( 'redirects' === $what && ! $n ) {
					continue;
				}
				echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'tseo_import_extra', 'source' => $key, 'what' => $what ), admin_url( 'admin-post.php' ) ), 'tseo_import_extra' ) ) . '">' . esc_html( $btn ) . '</a> ';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		SettingsIO::render();
	}

	public function import_extra(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_import_extra' );
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		$what   = isset( $_GET['what'] ) ? sanitize_key( wp_unslash( $_GET['what'] ) ) : '';
		if ( ! isset( \TotalSEO\Modules\Importer\Importer::SOURCES[ $source ] ) ) {
			$this->back( 'import', '' );
		}
		if ( 'redirects' === $what ) {
			$r = \TotalSEO\Modules\Importer\Importer::import_redirects( $source );
			/* translators: 1: redirects added, 2: redirects skipped */
			$msg = sprintf( __( '%1$d redirects imported, %2$d skipped (already existed or not valid).', 'total-seo' ), $r['added'], $r['skipped'] );
		} else {
			$n = \TotalSEO\Modules\Importer\Importer::import_settings( $source );
			/* translators: %d: number of settings */
			$msg = sprintf( _n( '%d setting imported.', '%d settings imported.', $n, 'total-seo' ), $n );
		}
		set_transient( 'tseo_info_' . get_current_user_id(), $msg, 60 );
		$this->back( 'import', '' );
	}

	private function tab_schema(): void {
		$s = Settings::all();
		$this->form_open( 'schema' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th>' . esc_html__( 'The site is', 'total-seo' ) . '</th><td><select name="schema_entity">';
		foreach ( array( 'Organization' => __( 'An organization or business', 'total-seo' ), 'Person' => __( 'A person', 'total-seo' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['schema_entity'], $v, false ), esc_html( $l ) );
		}
		echo '</select></td></tr><tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><td>';
		$this->text( 'schema_name', (string) $s['schema_name'], 'regular-text' );
		echo '<p class="description">' . esc_html__( 'Leave empty to use the site title.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Logo or photo', 'total-seo' ) . '</th><td>';
		printf( '<input type="url" class="large-text" id="tseo_schema_logo" name="schema_logo" value="%s" />', esc_attr( (string) $s['schema_logo'] ) );
		echo '<p><button type="button" class="button" id="tseo-pick-logo">' . esc_html__( 'Select image', 'total-seo' ) . '</button></p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Profiles (sameAs)', 'total-seo' ) . '</th><td>';
		printf( '<textarea class="large-text code" rows="4" name="schema_same_as">%s</textarea>', esc_textarea( (string) $s['schema_same_as'] ) );
		echo '<p class="description">' . esc_html__( 'One URL per line: social networks, Wikipedia, LinkedIn…', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Site graph', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'schema_search', ! empty( $s['schema_search'] ), __( 'Add the site search box (SearchAction)', 'total-seo' ) );
		$this->checkbox( 'schema_breadcrumbs', ! empty( $s['schema_breadcrumbs'] ), __( 'Add breadcrumbs (BreadcrumbList)', 'total-seo' ) );
		echo '</td></tr><tr><th>' . esc_html__( 'Default type per content type', 'total-seo' ) . '</th><td>';
		echo '<datalist id="tseo-schema-types">';
		foreach ( array_keys( $this->schema_types() ) as $type ) {
			echo '<option value="' . esc_attr( $type ) . '"></option>';
		}
		echo '</datalist>';
		$defaults = (array) $s['schema_defaults'];
		foreach ( $this->post_type_choices() as $slug => $label ) {
			printf(
				'<p><label style="display:inline-block;min-width:160px">%s</label> <input type="text" list="tseo-schema-types" name="schema_defaults[%s]" value="%s" placeholder="%s" /></p>',
				esc_html( $label ),
				esc_attr( $slug ),
				esc_attr( (string) ( $defaults[ $slug ] ?? '' ) ),
				esc_attr__( 'None', 'total-seo' )
			);
		}
		echo '<p class="description">' . esc_html__( 'Any schema.org type (BlogPosting, Product, Event, Recipe, Course…). Each page can override it in the Schema tab of its editor panel, where you can add any items and properties.', 'total-seo' ) . '</p></td></tr></table>';
		?>
		<script>
		document.getElementById('tseo-pick-logo').addEventListener('click', function () {
			var f = wp.media({ multiple: false, library: { type: 'image' } });
			f.on('select', function () { document.getElementById('tseo_schema_logo').value = f.state().get('selection').first().toJSON().url; });
			f.open();
		});
		</script>
		<?php
		$this->form_close();
	}

	private function tab_llms(): void {
		$s = Settings::all();

		echo '<div class="tseo-cards"><div class="tseo-card"><h3>llms.txt</h3><p><a href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/llms.txt' ) ) . '</a></p><p class="description">' . esc_html__( 'Virtual file, rebuilt automatically when you publish, edit or delete content.', 'total-seo' ) . '</p></div></div>';

		$this->form_open( 'llms' );
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Introduction (optional)', 'total-seo' ) . '</th><td>';
		printf( '<textarea class="large-text" rows="4" name="llms_intro">%s</textarea>', esc_textarea( (string) $s['llms_intro'] ) );
		echo '<p class="description">' . esc_html__( 'Shown after the site description. Explain who you are, what the site offers and who it is for.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Content types', 'total-seo' ) . '</th><td>';
		foreach ( $this->post_type_choices() as $slug => $label ) {
			$this->checkbox( 'llms_post_types[]', in_array( $slug, (array) $s['llms_post_types'], true ), $label, $slug );
		}
		echo '<p class="description">' . esc_html__( 'Leave all unchecked to use pages, posts and products (if available).', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Items per section', 'total-seo' ) . '</th><td>';
		printf( '<input type="number" min="5" max="100" name="llms_limit" value="%d" />', (int) $s['llms_limit'] );
		echo '</td></tr><tr><th>' . esc_html__( 'Key pages', 'total-seo' ) . '</th><td>';
		$this->checkbox( 'llms_pillar_only', ! empty( $s['llms_pillar_only'] ), __( 'List only the pages marked as key pages', 'total-seo' ) );
		echo '<p class="description">' . esc_html__( 'Mark a page in the Advanced tab of its editor panel ("Include in llms.txt as a key page"). Key pages are always listed first.', 'total-seo' ) . '</p></td></tr></table>';
		$this->form_close();

		echo '<h2>' . esc_html__( 'Preview', 'total-seo' ) . '</h2>';
		echo '<pre style="background:#fff;border:1px solid #c3c4c7;padding:12px;max-width:900px;max-height:320px;overflow:auto;white-space:pre-wrap">' . esc_html( mb_substr( \TotalSEO\Modules\Llms\Llms::build(), 0, 4000 ) ) . '</pre>';

		echo '<h2>' . esc_html__( 'Suggestions to be found by AI assistants', 'total-seo' ) . '</h2><ul style="list-style:disc;margin-left:20px;max-width:900px">';
		$tips = array(
			__( 'Write a clear introduction: who you are, what you offer and who it is for.', 'total-seo' ),
			__( 'Mark your most important pages as key pages and keep their meta descriptions short and factual.', 'total-seo' ),
			__( 'Structure content with descriptive headings (H2/H3), ideally phrased as questions, and answer them directly in the first lines.', 'total-seo' ),
			__( 'Show the author and the update date, and add structured data (schema.org).', 'total-seo' ),
			__( 'Do not block the AI crawlers you want to appear in (Sitemap & robots tab). Blocking training crawlers while allowing search crawlers is a common choice.', 'total-seo' ),
			__( 'llms.txt is an emerging proposal and no major AI provider has confirmed that it uses it. Treat it as a low-cost extra, not as a ranking factor.', 'total-seo' ),
		);
		foreach ( $tips as $tip ) {
			echo '<li>' . esc_html( $tip ) . '</li>';
		}
		echo '</ul>';
	}

	private function tab_htaccess(): void {
		$s = Settings::all();

		if ( ! \TotalSEO\Modules\Htaccess\Htaccess::supported() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This server does not look like Apache or LiteSpeed (it may be Nginx), so .htaccess rules would have no effect.', 'total-seo' ) . '</p></div>';
			return;
		}
		echo '<p>' . esc_html__( 'Optional rules written to a marked block in .htaccess. Before each change a backup is created and the site is checked: if it returns a server error, the previous file is restored automatically. Keep FTP or hosting file access at hand just in case.', 'total-seo' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tseo_htaccess" />';
		wp_nonce_field( 'tseo_htaccess' );
		echo '<table class="form-table" role="presentation">';
		foreach ( \TotalSEO\Modules\Htaccess\Htaccess::options() as $key => $info ) {
			echo '<tr><th>' . esc_html( $info[0] ) . '</th><td>';
			$this->checkbox( "htaccess[$key]", ! empty( $s['htaccess'][ $key ] ), __( 'Enable', 'total-seo' ) );
			echo '<p class="description">' . esc_html( $info[1] ) . '</p></td></tr>';
		}
		echo '</table><p>';
		submit_button( __( 'Apply to .htaccess', 'total-seo' ), 'primary', 'do', false, array( 'value' => 'apply' ) );
		echo ' ';
		submit_button( __( 'Remove Total SEO rules', 'total-seo' ), 'secondary', 'do', false, array( 'value' => 'remove' ) );
		echo '</p></form>';

		$current = \TotalSEO\Modules\Htaccess\Htaccess::current();
		if ( $current ) {
			echo '<h2>' . esc_html__( 'Current block', 'total-seo' ) . '</h2><pre style="background:#fff;border:1px solid #c3c4c7;padding:12px;max-width:900px;overflow:auto">' . esc_html( implode( "\n", $current ) ) . '</pre>';
		}
	}

	private function tab_help(): void {
		$guides = array(
			__( 'Getting started', 'total-seo' )          => __( 'Open any post or page: the Total SEO panel below the editor has the focus keyword, SEO title, meta description, social data and advanced options. Leave title and description empty to use the automatic defaults defined in the General tab.', 'total-seo' ),
			__( 'Sitemap and robots.txt', 'total-seo' )   => __( 'Both files are virtual: nothing is written to disk and they update by themselves when content changes. If you have a physical robots.txt in your site root, delete it so the generated one is used.', 'total-seo' ),
			__( 'Redirects', 'total-seo' )                => __( 'Add 301 redirects manually or from the 404 log. Changing the URL of published content creates the redirect for you. Regular expressions are supported.', 'total-seo' ),
			__( 'Google: get the PageSpeed Insights API key', 'total-seo' ) => array(
				__( 'Go to console.cloud.google.com and sign in with a Google account.', 'total-seo' ),
				__( 'Create a project (top bar, project selector, New project) or pick an existing one.', 'total-seo' ),
				__( 'Open APIs and services, then Library, search for PageSpeed Insights API and click Enable.', 'total-seo' ),
				__( 'Open APIs and services, then Credentials, click Create credentials and choose API key.', 'total-seo' ),
				__( 'Copy the key. Optionally click Restrict key and limit it to the PageSpeed Insights API.', 'total-seo' ),
				__( 'Paste it in the Google tab. The key is free; without it Google allows very few requests per day.', 'total-seo' ),
			),
			__( 'Google: connect Search Console and Analytics 4', 'total-seo' ) => array(
				__( 'In the same Google Cloud project, open APIs and services, then Library, and enable Google Search Console API and Google Analytics Data API.', 'total-seo' ),
				__( 'Open IAM and administration, then Service accounts, and click Create service account. Give it any name and finish without assigning roles.', 'total-seo' ),
				__( 'Open the new account, go to the Keys tab, click Add key, Create new key, choose JSON and download the file. Keep it private.', 'total-seo' ),
				__( 'Copy the e-mail address of the service account (it ends in iam.gserviceaccount.com).', 'total-seo' ),
				__( 'In Search Console, open Settings, Users and permissions, Add user: paste that e-mail with the Restricted (read) permission.', 'total-seo' ),
				__( 'In Google Analytics, open Admin, Property access management, Add user: paste that e-mail with the Viewer role.', 'total-seo' ),
				__( 'In the Google tab, paste the whole content of the JSON file, the Search Console property (for example sc-domain:example.com) and the GA4 property ID (Admin, Property details).', 'total-seo' ),
				__( 'Save and press the buttons to load the reports. If Google answers with permission denied, check that the e-mail was added in both places and the APIs are enabled.', 'total-seo' ),
			),
			__( 'Google Ads and AdSense', 'total-seo' ) => array(
				__( 'Tracking: in the Tools tab paste your Google Ads conversion ID (it looks like AW-1234567890, found in Google Ads under Goals, Conversions, Tag setup) and, for AdSense, your publisher ID (ca-pub-…, found in AdSense under Account, Account information). Both load only after the visitor accepts marketing cookies when the cookie banner is on.', 'total-seo' ),
				__( 'Conversion events (a purchase, a form) are best created inside Google Ads or Tag Manager; use Tag Manager if you need several of them.', 'total-seo' ),
				__( 'ads.txt: with an AdSense ID, /ads.txt is served for you. Then, in AdSense, open Sites and check that the ads.txt status is Authorized.', 'total-seo' ),
				__( 'Reports: Total SEO does not read Ads or AdSense numbers. Google only gives that data through its Ads API (it needs an approved developer token) and an interactive Google sign-in, which would mean running extra code and storing extra tokens. Look at the numbers in Google Ads and AdSense.', 'total-seo' ),
			),
			__( 'Meta Ads (Facebook and Instagram) and the Pixel', 'total-seo' ) => array(
				__( 'Meta Ads use the same Pixel as Facebook and Instagram: nothing else has to be installed on the site.', 'total-seo' ),
				__( 'In Meta Events Manager, create or open your Pixel and copy its ID (digits only). Paste it in the Tools tab as Facebook Pixel ID.', 'total-seo' ),
				__( 'With WooCommerce, keep "Shop events" on: the Pixel then also reports ViewContent, AddToCart, InitiateCheckout and Purchase, which Meta needs to optimise your ads.', 'total-seo' ),
				__( 'To sell from Facebook and Instagram shops, turn on the Product feed module and add its address as a data source in Meta Commerce Manager.', 'total-seo' ),
				__( 'The server-side Conversions API is not included. The Pixel alone works, but browsers that block it will not be counted.', 'total-seo' ),
			),
			__( 'Varnish, Cloudflare and other edge caches', 'total-seo' ) => array(
				__( 'In the CDN tab, turn on "Send cache headers": public pages tell the edge to keep them, and the cart, checkout, account and logged-in visitors are never cached.', 'total-seo' ),
				__( 'Varnish: write its address in the CDN tab and allow PURGE requests from this server in your VCL. Every purge of the page cache is then forwarded to it.', 'total-seo' ),
				__( 'Cloudflare: enter the zone ID and an API token with the Cache Purge permission. Also create a Cache Rule that makes HTML "Eligible for cache" and respects the origin headers, because Cloudflare does not cache HTML by default.', 'total-seo' ),
				__( 'Check the headers with your browser: a cached page answers with Age or CF-Cache-Status: HIT.', 'total-seo' ),
			),
			__( 'Page builders', 'total-seo' ) => __( 'Total SEO works with the block editor, Elementor, Divi, WPBakery, Beaver Builder, Bricks, Oxygen, Breakdance, Avada and any builder that renders through WordPress. Its SEO panel stays on the normal edit screen of each post (not inside the builder). Titles, descriptions, the AI autopilot, the audit and the broken link scan read the text from builder data too. Optimizations, cookie scripts and the page cache stay out of the way while a builder is open or previewing. If a builder page shows a visual problem, exclude it from Speed with the tseo_speed_skip filter.', 'total-seo' ),
		);
		echo '<div class="tseo-help">';
		foreach ( $guides as $title => $body ) {
			$lines = is_array( $body ) ? $body : array();
			if ( $lines ) {
				echo '<details><summary>' . esc_html( $title ) . '</summary><ol>';
				foreach ( $lines as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ol></details>';
			} else {
				echo '<details><summary>' . esc_html( $title ) . '</summary><p>' . esc_html( $body ) . '</p></details>';
			}
		}
		echo '</div>';
	}

	/* -------------------------------------------------------------- Handlers */

	private function row_url( string $do, int $id ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'tseo_row', 'do' => $do, 'id' => $id ), admin_url( 'admin-post.php' ) ), 'tseo_row_' . $do . $id );
	}

	private function back( string $tab, string $msg ): void {
		wp_safe_redirect( $this->url( $tab, array( 'tseo_msg' => $msg ) ) );
		exit;
	}

	public function row_action(): void {
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_row_' . $do . $id );

		switch ( $do ) {
			case 'delete':
				Redirects::delete( $id );
				$this->back( 'redirects', 'deleted' );
				break;
			case 'toggle':
				Redirects::toggle( $id );
				$this->back( 'redirects', 'saved' );
				break;
			case 'del404':
				Redirects::delete_404( $id );
				$this->back( '404', 'deleted' );
				break;
			case 'clear404':
				Redirects::delete_404( 0 );
				$this->back( '404', 'deleted' );
				break;
		}
		$this->back( 'general', '' );
	}

	/** Chained batches: each step redirects to the next one until the images are done. */
	public function htaccess_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_htaccess' );

		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$s       = Settings::all();
		$enabled = array();
		if ( 'apply' === $do ) {
			$posted = isset( $_POST['htaccess'] ) && is_array( $_POST['htaccess'] ) ? wp_unslash( $_POST['htaccess'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			foreach ( array_keys( \TotalSEO\Modules\Htaccess\Htaccess::options() ) as $key ) {
				$enabled[ $key ] = empty( $posted[ $key ] ) ? 0 : 1;
			}
		} else {
			foreach ( array_keys( $s['htaccess'] ) as $key ) {
				$enabled[ $key ] = 0;
			}
		}

		$result = \TotalSEO\Modules\Htaccess\Htaccess::apply( 'apply' === $do ? $enabled : array() );
		if ( is_wp_error( $result ) ) {
			set_transient( 'tseo_error_' . get_current_user_id(), $result->get_error_message(), 60 );
			$this->back( 'htaccess', '' );
		}
		$s['htaccess'] = $enabled;
		Settings::save( $s );
		$this->back( 'htaccess', 'htok' );
	}

	public function redirect_add(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_redirect_add' );
		$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		$type   = isset( $_POST['type'] ) ? (int) $_POST['type'] : 301;
		$result = Redirects::add( $source, $target, $type, ! empty( $_POST['regex'] ) );

		if ( is_wp_error( $result ) ) {
			set_transient( 'tseo_error_' . get_current_user_id(), $result->get_error_message(), 60 );
			$this->back( 'redirects', '' );
		}
		$this->back( 'redirects', 'added' );
	}

	/** Keep only values that are in the allowed list. */
	private function subset( $input, array $allowed ): array {
		return array_values( array_intersect( array_map( 'sanitize_text_field', (array) $input ), $allowed ) );
	}

	public function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_save' );

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';
		$in  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is sanitized below.
		$s   = Settings::all();
		$str = static fn( string $k ): string => isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		$on  = static fn( string $k ): int => empty( $in[ $k ] ) ? 0 : 1;

		switch ( $tab ) {
			case 'general':
				$before = $s['modules'];
				foreach ( array_keys( self::module_names() ) as $m ) { // Only the modules shown: one of an add-on that is switched off keeps its value.
					$s['modules'][ $m ] = ! empty( $in['modules'][ $m ] ) ? 1 : 0;
				}
				if ( $before !== $s['modules'] ) {
					update_option( 'total_seo_needs_flush', 1, true );
				}
				$s['separator']           = in_array( $str( 'separator' ), self::SEPARATORS, true ) ? $str( 'separator' ) : '-';
				$s['title_template']      = $str( 'title_template' );
				$s['title_home']          = $str( 'title_home' );
				$s['title_archive']       = $str( 'title_archive' );
				$s['desc_template']       = $str( 'desc_template' );
				$s['delete_on_uninstall'] = $on( 'delete_on_uninstall' );
				break;

			case 'content':
				$s['noindex_post_types'] = $this->subset( $in['noindex_post_types'] ?? array(), array_keys( $this->post_type_choices() ) );
				$s['noindex_taxonomies'] = $this->subset( $in['noindex_taxonomies'] ?? array(), array_keys( $this->taxonomy_choices() ) );
				$s['noindex_author']     = $on( 'noindex_author' );
				$s['noindex_date']       = $on( 'noindex_date' );
				$s['noindex_search']     = $on( 'noindex_search' );
				$s['breadcrumbs_sep']    = isset( $in['breadcrumbs_sep'] ) && is_string( $in['breadcrumbs_sep'] ) ? mb_substr( sanitize_text_field( $in['breadcrumbs_sep'] ), 0, 5 ) : '›';
				$s['hreflang_lang']      = preg_replace( '/[^A-Za-z-]/', '', $str( 'hreflang_lang' ) );
				$s['hreflang_home']      = isset( $in['hreflang_home'] ) && is_string( $in['hreflang_home'] ) ? sanitize_textarea_field( $in['hreflang_home'] ) : '';
				break;

			case 'social':
				$s['og_enabled']       = $on( 'og_enabled' );
				$s['twitter_card']     = in_array( $str( 'twitter_card' ), array( 'summary', 'summary_large_image' ), true ) ? $str( 'twitter_card' ) : 'summary_large_image';
				$s['twitter_site']     = preg_replace( '/[^A-Za-z0-9_]/', '', $str( 'twitter_site' ) );
				$s['default_og_image'] = esc_url_raw( $str( 'default_og_image' ) );
				break;

			case 'files':
				$s['sitemap_post_types'] = $this->subset( $in['sitemap_post_types'] ?? array(), array_keys( $this->post_type_choices() ) );
				$s['sitemap_taxonomies'] = $this->subset( $in['sitemap_taxonomies'] ?? array(), array_keys( $this->taxonomy_choices() ) );
				$s['sitemap_per_page']   = max( 100, min( 2000, (int) ( $in['sitemap_per_page'] ?? 1000 ) ) );
				$s['robots_block_ai']    = $this->subset( $in['robots_block_ai'] ?? array(), array_keys( Robots::ai_bots() ) );
				$s['robots_custom']      = isset( $in['robots_custom'] ) && is_string( $in['robots_custom'] ) ? sanitize_textarea_field( $in['robots_custom'] ) : '';
				break;

			case 'links':
				$s['links_ignore'] = isset( $in['links_ignore'] ) && is_string( $in['links_ignore'] ) ? sanitize_textarea_field( $in['links_ignore'] ) : '';
				break;

			case 'ai':
				$s['ai_provider'] = isset( \TotalSEO\Modules\AI\Client::PROVIDERS[ $str( 'ai_provider' ) ] ) ? $str( 'ai_provider' ) : 'claude';
				$s['ai_model']    = $str( 'ai_model' );
				$s['ai_vision']   = $on( 'ai_vision' );
				$s['ai_lang']     = '' !== $str( 'ai_lang' ) ? $str( 'ai_lang' ) : 'auto';
				$s['ai_endpoint'] = isset( $in['ai_endpoint'] ) && is_string( $in['ai_endpoint'] ) ? esc_url_raw( trim( $in['ai_endpoint'] ) ) : '';
				if ( ! empty( $in['ai_key_clear'] ) ) {
					$s['ai_key'] = '';
				} elseif ( '' !== trim( (string) ( $in['ai_key'] ?? '' ) ) ) {
					$s['ai_key'] = \TotalSEO\Modules\AI\Client::encrypt( trim( (string) $in['ai_key'] ) );
				}
				break;

			case 'images':
				$s['images_auto']        = $on( 'images_auto' );
				$s['images_ai']          = $on( 'images_ai' );
				$s['images_runtime_alt'] = $on( 'images_runtime_alt' );
				$s['images_source']      = in_array( $str( 'images_source' ), array( 'both', 'parent', 'filename' ), true ) ? $str( 'images_source' ) : 'both';
				foreach ( array( 'alt', 'title', 'caption', 'description' ) as $field ) {
					$s['images_fields'][ $field ] = empty( $in['images_fields'][ $field ] ) ? 0 : 1;
				}
				break;

			case 'schema':
				$types                = $this->schema_types();
				$s['schema_entity']   = 'Person' === $str( 'schema_entity' ) ? 'Person' : 'Organization';
				$s['schema_name']     = $str( 'schema_name' );
				$s['schema_logo']     = esc_url_raw( $str( 'schema_logo' ) );
				$s['schema_same_as']  = isset( $in['schema_same_as'] ) && is_string( $in['schema_same_as'] ) ? sanitize_textarea_field( $in['schema_same_as'] ) : '';
				$s['schema_search']      = $on( 'schema_search' );
				$s['schema_breadcrumbs'] = $on( 'schema_breadcrumbs' );
				$defaults = array();
				foreach ( array_keys( $this->post_type_choices() ) as $pt ) {
					$v               = isset( $in['schema_defaults'][ $pt ] ) && is_string( $in['schema_defaults'][ $pt ] ) ? sanitize_text_field( $in['schema_defaults'][ $pt ] ) : '';
					$defaults[ $pt ] = ( '' === $v || isset( $types[ $v ] ) ) ? $v : '';
				}
				$s['schema_defaults'] = $defaults;
				break;

			case 'llms':
				$s['llms_intro']       = isset( $in['llms_intro'] ) && is_string( $in['llms_intro'] ) ? sanitize_textarea_field( $in['llms_intro'] ) : '';
				$s['llms_post_types']  = $this->subset( $in['llms_post_types'] ?? array(), array_keys( $this->post_type_choices() ) );
				$s['llms_limit']       = max( 5, min( 100, (int) ( $in['llms_limit'] ?? 20 ) ) );
				$s['llms_pillar_only'] = $on( 'llms_pillar_only' );
				break;

			case 'redirects':
				$s['redirect_on_slug'] = $on( 'redirect_on_slug' );
				$s['log_404']          = $on( 'log_404' );
				break;

			default:
				$s = (array) apply_filters( 'tseo_save_tab_' . $tab, $s, $in ); // A tab of an add-on.
		}

		Settings::save( $s );
		do_action( 'tseo_settings_saved', $tab, $s ); // Add-ons follow the module switches (schedules) and clear their caches.
		Sitemap::invalidate();
		$this->back( isset( $this->tabs()[ $tab ] ) ? $tab : 'general', 'saved' );
	}
}
