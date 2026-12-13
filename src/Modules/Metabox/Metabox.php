<?php
namespace TotalSEO\Modules\Metabox;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Editor panel: focus keyword, title, description, social, robots, live analysis.
 * Works in the block editor and the classic editor; analysis runs in the browser.
 */
final class Metabox {

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		( new Suggest() )->register();
		( new TermFields() )->register();
	}

	/** @return string[] */
	private function post_types(): array {
		$types = get_post_types( array( 'public' => true, 'show_ui' => true ) );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	public function add(): void {
		foreach ( $this->post_types() as $type ) {
			add_meta_box( 'total-seo', 'Total SEO', array( $this, 'render' ), $type, 'normal', 'high' );
		}
	}

	public function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, $this->post_types(), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'total-seo-admin', TSEO_URL . 'assets/css/admin.css', array(), TSEO_VERSION );
		wp_enqueue_script( 'total-seo-analyzer', TSEO_URL . 'assets/js/analyzer.js', array(), TSEO_VERSION, true );
		$deps = array( 'total-seo-analyzer' );
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			$deps = array_merge( $deps, array( 'wp-data', 'wp-editor' ) );
		}
		wp_enqueue_script( 'total-seo-metabox', TSEO_URL . 'assets/js/metabox.js', $deps, TSEO_VERSION, true );
		if ( Settings::module_enabled( 'schema' ) ) {
			wp_enqueue_script( 'total-seo-schema-builder', TSEO_URL . 'assets/js/schema-builder.js', array( 'total-seo-metabox' ), TSEO_VERSION, true );
			wp_localize_script(
				'total-seo-schema-builder',
				'TSEOSchema',
				array(
					'vocabUrl' => TSEO_URL . 'data/schema-vocab.json?ver=' . TSEO_VERSION,
					'i18n'     => array(
						'addItem'     => __( 'Add item', 'total-seo' ),
						'itemType'    => __( 'Type (any schema.org type)', 'total-seo' ),
						'addProp'     => __( 'Add property', 'total-seo' ),
						'propName'    => __( 'Property name', 'total-seo' ),
						'remove'      => __( 'Remove', 'total-seo' ),
						'loading'     => __( 'Loading schema.org vocabulary…', 'total-seo' ),
						'loadError'   => __( 'Could not load the schema.org vocabulary. You can still edit the JSON-LD below.', 'total-seo' ),
						'unknownType' => __( 'Unknown schema.org type.', 'total-seo' ),
						'variables'   => __( 'Variables: %%title%%, %%excerpt%%, %%url%%, %%image%%, %%author%%, %%date_published%%, %%date_modified%%.', 'total-seo' ),
						'text'        => __( 'Text', 'total-seo' ),
						'yes'         => __( 'Yes', 'total-seo' ),
						'no'          => __( 'No', 'total-seo' ),
						'pick'        => __( '— choose —', 'total-seo' ),
					),
				)
			);
		}
		wp_enqueue_script( 'total-seo-suggest', TSEO_URL . 'assets/js/suggest.js', array( 'total-seo-metabox' ), TSEO_VERSION, true );
		wp_localize_script(
			'total-seo-suggest',
			'TSEOSuggest',
			array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'tseo_suggest' ),
				'label'  => __( 'Suggest internal links', 'total-seo' ),
				'busy'   => __( 'Searching…', 'total-seo' ),
				'none'   => __( 'No related content found.', 'total-seo' ),
				'copy'   => __( 'Copy link', 'total-seo' ),
				'copied' => __( 'Copied', 'total-seo' ),
				'anchor' => __( 'anchor text', 'total-seo' ),
			)
		);
		wp_localize_script(
			'total-seo-metabox',
			'TSEO',
			array(
				'titleTemplate' => (string) Settings::get( 'title_template' ),
				'homeTemplate'  => (string) Settings::get( 'title_home' ),
				'descTemplate'  => (string) Settings::get( 'desc_template' ),
				'sep'           => (string) Settings::get( 'separator' ),
				'siteName'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'tagline'       => wp_strip_all_tags( get_bloginfo( 'description' ) ),
				'siteUrl'       => home_url( '/' ),
				'locale'        => get_locale(),
				'builderText'   => self::builder_text(),
				'ai'            => ( Settings::module_enabled( 'ai' ) && \TotalSEO\Modules\AI\Client::ready() ) ? array(
					'url'   => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'tseo_ai' ),
					'label' => __( 'Write with AI', 'total-seo' ),
					'busy'  => __( 'Writing…', 'total-seo' ),
				) : null,
				'i18n'          => self::strings(),
			)
		);
	}

	public function render( \WP_Post $post ): void {
		wp_nonce_field( 'tseo_save', 'tseo_nonce' );
		$m = static fn( string $k ): string => (string) get_post_meta( $post->ID, '_tseo_' . $k, true );
		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
		?>
		<div id="tseo-box" class="tseo-box" data-front="<?php echo $is_front ? '1' : '0'; ?>">
			<div class="tseo-head"><span id="tseo-light" class="tseo-light"></span><strong id="tseo-light-label"></strong></div>
			<div class="tseo-tabs" role="tablist">
				<button type="button" class="tseo-tab is-active" data-tab="seo"><?php esc_html_e( 'SEO', 'total-seo' ); ?></button>
				<button type="button" class="tseo-tab" data-tab="read"><?php esc_html_e( 'Readability', 'total-seo' ); ?></button>
				<button type="button" class="tseo-tab" data-tab="social"><?php esc_html_e( 'Social', 'total-seo' ); ?></button>
				<?php if ( \TotalSEO\Settings::module_enabled( 'schema' ) ) : ?>
				<button type="button" class="tseo-tab" data-tab="schema"><?php esc_html_e( 'Schema', 'total-seo' ); ?></button>
				<?php endif; ?>
				<?php if ( \TotalSEO\Settings::module_enabled( 'scripts' ) ) : ?>
				<button type="button" class="tseo-tab" data-tab="perf"><?php esc_html_e( 'Scripts', 'total-seo' ); ?></button>
				<?php endif; ?>
				<button type="button" class="tseo-tab" data-tab="adv"><?php esc_html_e( 'Advanced', 'total-seo' ); ?></button>
			</div>

			<div class="tseo-pane is-active" data-pane="seo">
				<label for="tseo_focuskw"><?php esc_html_e( 'Focus keyword', 'total-seo' ); ?></label>
				<input type="text" id="tseo_focuskw" name="tseo[focuskw]" value="<?php echo esc_attr( $m( 'focuskw' ) ); ?>" />

				<div class="tseo-snippet" id="tseo-snippet" aria-hidden="true">
					<div class="tseo-snippet-url"></div>
					<div class="tseo-snippet-title"></div>
					<div class="tseo-snippet-desc"></div>
				</div>

				<label for="tseo_title"><?php esc_html_e( 'SEO title', 'total-seo' ); ?> <span class="tseo-count" data-count-for="tseo_title" data-max="60"></span></label>
				<input type="text" id="tseo_title" name="tseo[title]" value="<?php echo esc_attr( $m( 'title' ) ); ?>" />

				<label for="tseo_desc"><?php esc_html_e( 'Meta description', 'total-seo' ); ?> <span class="tseo-count" data-count-for="tseo_desc" data-max="160"></span></label>
				<textarea id="tseo_desc" name="tseo[desc]" rows="3"><?php echo esc_textarea( $m( 'desc' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Leave title and description empty to use the automatic defaults (shown as placeholder). Variables: %%title%%, %%sitename%%, %%sep%%, %%excerpt%%, %%category%%.', 'total-seo' ); ?></p>

				<ul class="tseo-checks" id="tseo-checks-seo"></ul>
				<div id="tseo-suggest" style="margin-top:10px"></div>
			</div>

			<div class="tseo-pane" data-pane="read"><ul class="tseo-checks" id="tseo-checks-read"></ul></div>

			<div class="tseo-pane" data-pane="social">
				<label for="tseo_og_title"><?php esc_html_e( 'Social title', 'total-seo' ); ?></label>
				<input type="text" id="tseo_og_title" name="tseo[og_title]" value="<?php echo esc_attr( $m( 'og_title' ) ); ?>" />
				<label for="tseo_og_desc"><?php esc_html_e( 'Social description', 'total-seo' ); ?></label>
				<textarea id="tseo_og_desc" name="tseo[og_desc]" rows="2"><?php echo esc_textarea( $m( 'og_desc' ) ); ?></textarea>
				<label for="tseo_og_image"><?php esc_html_e( 'Social image', 'total-seo' ); ?></label>
				<input type="url" id="tseo_og_image" name="tseo[og_image]" value="<?php echo esc_attr( $m( 'og_image' ) ); ?>" />
				<p><button type="button" class="button" id="tseo-pick-image"><?php esc_html_e( 'Select image', 'total-seo' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Empty fields fall back to the SEO title, the meta description and the featured image.', 'total-seo' ); ?></p>
			</div>

			<?php if ( \TotalSEO\Settings::module_enabled( 'schema' ) ) : ?>
			<?php $schema = $m( 'schema' ); ?>
			<div class="tseo-pane" data-pane="schema">
				<p><label style="display:inline"><input type="checkbox" id="tseo_schema_off" name="tseo[schema_off]" value="1" <?php checked( '[]', $schema ); ?> /> <?php esc_html_e( 'No structured data for this content', 'total-seo' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'Without custom items, the default for this content type is used (see Total SEO → Schema). Add items to replace it. Any schema.org type is available.', 'total-seo' ); ?></p>
				<div id="tseo-schema-builder"></div>
				<details style="margin-top:10px"><summary><?php esc_html_e( 'JSON-LD (advanced)', 'total-seo' ); ?></summary>
					<textarea id="tseo_schema" name="tseo[schema]" rows="8" class="code"><?php echo esc_textarea( '[]' === $schema ? '' : $schema ); ?></textarea>
				</details>
			</div>
			<?php endif; ?>

			<?php if ( \TotalSEO\Settings::module_enabled( 'scripts' ) ) : ?>
			<div class="tseo-pane" data-pane="perf">
				<?php $this->render_scripts( $post ); ?>
			</div>
			<?php endif; ?>

			<div class="tseo-pane" data-pane="adv">
				<label for="tseo_noindex"><?php esc_html_e( 'Search engine visibility', 'total-seo' ); ?></label>
				<select id="tseo_noindex" name="tseo[noindex]">
					<option value="" <?php selected( $m( 'noindex' ), '' ); ?>><?php esc_html_e( 'Default for this content type', 'total-seo' ); ?></option>
					<option value="0" <?php selected( $m( 'noindex' ), '0' ); ?>><?php esc_html_e( 'Always index', 'total-seo' ); ?></option>
					<option value="1" <?php selected( $m( 'noindex' ), '1' ); ?>><?php esc_html_e( 'Do not index (noindex)', 'total-seo' ); ?></option>
				</select>
				<p><label><input type="checkbox" name="tseo[nofollow]" value="1" <?php checked( $m( 'nofollow' ), '1' ); ?> /> <?php esc_html_e( 'Do not follow links (nofollow)', 'total-seo' ); ?></label></p>
				<?php if ( \TotalSEO\Settings::module_enabled( 'llms' ) ) : ?>
				<p><label><input type="checkbox" name="tseo[llms]" value="1" <?php checked( $m( 'llms' ), '1' ); ?> /> <?php esc_html_e( 'Include in llms.txt as a key page', 'total-seo' ); ?></label></p>
				<?php endif; ?>
				<label for="tseo_canonical"><?php esc_html_e( 'Canonical URL', 'total-seo' ); ?></label>
				<input type="url" id="tseo_canonical" name="tseo[canonical]" value="<?php echo esc_attr( $m( 'canonical' ) ); ?>" />
			</div>
		</div>
		<?php
	}

	private function render_scripts( \WP_Post $post ): void {
		$seen = get_post_meta( $post->ID, '_tseo_seen', true );
		$seen = is_array( $seen ) ? $seen : array();
		$off  = \TotalSEO\Modules\Scripts\Scripts::disabled_for_post( $post->ID );
		echo '<p class="description">' . esc_html__( 'Turn off scripts and styles that this page does not need. Open the page on the site while logged in so they appear here. Test the page afterwards: some scripts are needed by others.', 'total-seo' ) . '</p>';
		if ( 'live' !== \TotalSEO\Settings::get( 'scripts_mode' ) ) {
			echo '<p class="description"><strong>' . esc_html__( 'Test mode: changes only affect administrators who are logged in.', 'total-seo' ) . '</strong></p>';
		}
		$any = false;
		foreach ( array( 'script' => __( 'Scripts', 'total-seo' ), 'style' => __( 'Styles', 'total-seo' ) ) as $type => $title ) {
			$list = (array) ( $seen[ $type ] ?? array() );
			foreach ( $off[ $type ] as $h ) {
				$list += array( $h => '' );
			}
			ksort( $list );
			if ( ! $list ) {
				continue;
			}
			$any = true;
			echo '<h4>' . esc_html( $title ) . '</h4><div style="max-height:260px;overflow:auto">';
			foreach ( $list as $handle => $label ) {
				$handle = (string) $handle;
				if ( \TotalSEO\Modules\Scripts\Scripts::is_protected( $type, $handle ) ) {
					continue;
				}
				printf(
					'<label style="display:block"><input type="checkbox" name="tseo[off_%s][]" value="%s"%s /> <code>%s</code> <span class="description">%s</span></label>',
					esc_attr( $type ),
					esc_attr( $handle ),
					checked( in_array( $handle, $off[ $type ], true ), true, false ),
					esc_html( $handle ),
					esc_html( (string) $label )
				);
			}
			echo '</div>';
		}
		if ( ! $any ) {
			echo '<p>' . esc_html__( 'Nothing detected yet. View this page on the site while logged in, then reload this screen.', 'total-seo' ) . '</p>';
		}
	}

	public function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['tseo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tseo_nonce'] ) ), 'tseo_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['tseo'] ) && is_array( $_POST['tseo'] ) ? wp_unslash( $_POST['tseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$text = array( 'focuskw', 'title', 'og_title' );
		$area = array( 'desc', 'og_desc' );
		$urls = array( 'og_image', 'canonical' );

		foreach ( array_merge( $text, $area, $urls ) as $key ) {
			$raw = isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? trim( $in[ $key ] ) : '';
			if ( in_array( $key, $urls, true ) ) {
				$val = esc_url_raw( $raw );
			} elseif ( in_array( $key, $area, true ) ) {
				$val = sanitize_textarea_field( $raw );
			} else {
				$val = sanitize_text_field( $raw );
			}
			'' === $val ? delete_post_meta( $post_id, '_tseo_' . $key ) : update_post_meta( $post_id, '_tseo_' . $key, $val );
		}

		$noindex = isset( $in['noindex'] ) && is_string( $in['noindex'] ) ? $in['noindex'] : '';
		in_array( $noindex, array( '0', '1' ), true ) ? update_post_meta( $post_id, '_tseo_noindex', $noindex ) : delete_post_meta( $post_id, '_tseo_noindex' );

		! empty( $in['nofollow'] ) ? update_post_meta( $post_id, '_tseo_nofollow', '1' ) : delete_post_meta( $post_id, '_tseo_nofollow' );

		if ( \TotalSEO\Settings::module_enabled( 'schema' ) ) {
			$raw  = ! empty( $in['schema_off'] ) ? '[]' : ( isset( $in['schema'] ) && is_string( $in['schema'] ) ? $in['schema'] : '' );
			$json = \TotalSEO\Modules\Schema\Schema::sanitize_json( $raw );
			// update_post_meta() unslashes its value, so JSON backslashes must be slashed first.
			'' === $json ? delete_post_meta( $post_id, '_tseo_schema' ) : update_post_meta( $post_id, '_tseo_schema', wp_slash( $json ) );
		}

		if ( \TotalSEO\Settings::module_enabled( 'scripts' ) ) {
			$off = array();
			foreach ( array( 'script', 'style' ) as $type ) {
				$list = isset( $in[ 'off_' . $type ] ) && is_array( $in[ 'off_' . $type ] ) ? $in[ 'off_' . $type ] : array();
				$off[ $type ] = array_values( array_filter( array_unique( array_map( 'strval', $list ) ), array( \TotalSEO\Modules\Scripts\Scripts::class, 'valid_handle' ) ) );
			}
			// The form lists only detected handles: keep earlier choices only when the pane was shown (field present).
			if ( isset( $in['off_script'] ) || isset( $in['off_style'] ) || get_post_meta( $post_id, '_tseo_off', true ) ) {
				$has = $off['script'] || $off['style'];
				$has ? update_post_meta( $post_id, '_tseo_off', $off ) : delete_post_meta( $post_id, '_tseo_off' );
			}
		}

		if ( \TotalSEO\Settings::module_enabled( 'llms' ) ) {
			! empty( $in['llms'] ) ? update_post_meta( $post_id, '_tseo_llms', '1' ) : delete_post_meta( $post_id, '_tseo_llms' );
		}
	}

	/** Every string the browser-side analyser shows. %s are filled in order. */
	/** Text of builder-made pages (Elementor, Bricks, Oxygen…), whose content lives outside the editor. */
	private static function builder_text(): string {
		$post = get_post();
		if ( ! $post ) {
			return '';
		}
		$text = \TotalSEO\Support\Builders::text( $post );
		return mb_substr( $text, 0, 20000 );
	}

	public static function strings(): array {
		return array(
			'light_good'    => __( 'Good', 'total-seo' ),
			'light_ok'      => __( 'Needs improvement', 'total-seo' ),
			'light_bad'     => __( 'Problems found', 'total-seo' ),
			'kw_missing'    => __( 'Set a focus keyword to get SEO recommendations.', 'total-seo' ),
			'kw_title_ok'   => __( 'The focus keyword appears in the SEO title.', 'total-seo' ),
			'kw_title_bad'  => __( 'The focus keyword does not appear in the SEO title.', 'total-seo' ),
			'kw_desc_ok'    => __( 'The focus keyword appears in the meta description.', 'total-seo' ),
			'kw_desc_bad'   => __( 'The focus keyword does not appear in the meta description.', 'total-seo' ),
			'kw_slug_ok'    => __( 'The focus keyword appears in the URL slug.', 'total-seo' ),
			'kw_slug_bad'   => __( 'The focus keyword does not appear in the URL slug.', 'total-seo' ),
			'kw_intro_ok'   => __( 'The focus keyword appears in the first paragraph.', 'total-seo' ),
			'kw_intro_bad'  => __( 'The focus keyword does not appear in the first paragraph.', 'total-seo' ),
			'kw_head_ok'    => __( 'The focus keyword appears in a subheading.', 'total-seo' ),
			'kw_head_bad'   => __( 'The focus keyword does not appear in any subheading (H2 to H6).', 'total-seo' ),
			'kw_alt_ok'     => __( 'The focus keyword appears in an image alt text.', 'total-seo' ),
			'kw_alt_bad'    => __( 'The focus keyword does not appear in any image alt text.', 'total-seo' ),
			'density_ok'    => __( 'Keyword density is %s per 100 words (recommended: 0.5 to 2.5).', 'total-seo' ),
			'density_low'   => __( 'Keyword density is %s per 100 words. Use the keyword a bit more (recommended: 0.5 to 2.5).', 'total-seo' ),
			'density_high'  => __( 'Keyword density is %s per 100 words. This looks like keyword stuffing (recommended: 0.5 to 2.5).', 'total-seo' ),
			'title_ok'      => __( 'The SEO title length (%s characters) is good.', 'total-seo' ),
			'title_short'   => __( 'The SEO title is short (%s characters). Aim for 30 to 60.', 'total-seo' ),
			'title_long'    => __( 'The SEO title is long (%s characters) and may be cut off. Aim for 30 to 60.', 'total-seo' ),
			'desc_ok'       => __( 'The meta description length (%s characters) is good.', 'total-seo' ),
			'desc_auto'     => __( 'No meta description set: one is generated from your content.', 'total-seo' ),
			'desc_short'    => __( 'The meta description is short (%s characters). Aim for 120 to 160.', 'total-seo' ),
			'desc_long'     => __( 'The meta description is long (%s characters) and may be cut off. Aim for 120 to 160.', 'total-seo' ),
			'words_ok'      => __( 'The text has %s words.', 'total-seo' ),
			'words_low'     => __( 'The text has %s words. Aim for at least 300.', 'total-seo' ),
			'words_bad'     => __( 'The text has only %s words. Aim for at least 300.', 'total-seo' ),
			'int_ok'        => __( 'The text contains internal links.', 'total-seo' ),
			'int_bad'       => __( 'Add at least one internal link.', 'total-seo' ),
			'ext_ok'        => __( 'The text contains external links.', 'total-seo' ),
			'ext_bad'       => __( 'Consider linking to a trustworthy external source.', 'total-seo' ),
			'img_ok'        => __( 'The text contains images, all with alt text.', 'total-seo' ),
			'img_none'      => __( 'Add at least one image.', 'total-seo' ),
			'img_noalt'     => __( '%s images have no alt text.', 'total-seo' ),
			'short_text'    => __( 'The text is too short to analyse readability.', 'total-seo' ),
			'sent_ok'       => __( 'Sentence length is good (%s of %s sentences are longer than 20 words).', 'total-seo' ),
			'sent_ok2'      => __( 'Some sentences are long (%s of %s are longer than 20 words). Try to shorten a few.', 'total-seo' ),
			'sent_bad'      => __( 'Too many long sentences (%s of %s are longer than 20 words). Shorten them.', 'total-seo' ),
			'para_ok'       => __( 'No paragraph is longer than 150 words.', 'total-seo' ),
			'para_bad'      => __( '%s paragraphs are longer than 150 words. Split them.', 'total-seo' ),
			'head_ok'       => __( 'The text is well structured with subheadings.', 'total-seo' ),
			'head_bad'      => __( 'Add subheadings to break up the text (a text of this length needs at least %s).', 'total-seo' ),
			'ease_good'     => __( 'Reading ease score is %s (approximate): easy to read.', 'total-seo' ),
			'ease_mid'      => __( 'Reading ease score is %s (approximate): fairly difficult. Use shorter words and sentences.', 'total-seo' ),
			'ease_bad'      => __( 'Reading ease score is %s (approximate): difficult. Use shorter words and sentences.', 'total-seo' ),
			'chars'         => __( 'characters', 'total-seo' ),
		);
	}
}
