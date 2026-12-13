<?php
namespace TotalSEO\Admin;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Generic settings tabs for the newer modules: each tab is a list of sections and fields,
 * rendered and saved here, so a module needs no admin code of its own for plain settings.
 * Loaded only on the plugin's own screens.
 */
final class Panel {

	/** tab => array( label, modules that show it ) */
	public static function tabs(): array {
		return (array) apply_filters(
			'tseo_panel_tabs',
			array(
				'contenttools' => array( __( 'Content tools', 'total-seo' ), array( 'contenttools' ) ),
			)
		);
	}

	/** Tabs to show now, as tab => label. */
	public static function visible(): array {
		$out = array();
		foreach ( self::tabs() as $tab => $t ) {
			foreach ( $t[1] as $m ) {
				if ( Settings::module_enabled( $m ) ) {
					$out[ $tab ] = $t[0];
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Sections per tab. A field: key, type (check, text, number, select, textarea, html, color, url, password, types, multi, slug), label, help, options, min, max.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public static function schema(): array {
		return (array) apply_filters( 'tseo_panel_schema', self::core_schema() );
	}

	private static function core_schema(): array {
		$yes = static fn( string $k, string $l, string $h = '' ): array => array( 'key' => $k, 'type' => 'check', 'label' => $l, 'help' => $h );
		return array(
			'contenttools' => array(
				array(
					'title'  => __( 'Where to use it', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'ct_types', 'type' => 'types', 'label' => __( 'Content types that get the automatic extras', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'Table of contents', 'total-seo' ),
					'desc'   => __( 'Built from the headings of the post. Use [tseo_toc] to place it yourself.', 'total-seo' ),
					'fields' => array(
						$yes( 'ct_toc', __( 'Table of contents', 'total-seo' ) ),
						$yes( 'ct_toc_auto', __( 'Insert it automatically before the first heading', 'total-seo' ) ),
						array( 'key' => 'ct_toc_min', 'type' => 'number', 'min' => 2, 'max' => 20, 'label' => __( 'Minimum headings to show it', 'total-seo' ) ),
						array( 'key' => 'ct_toc_levels', 'type' => 'select', 'label' => __( 'Headings included', 'total-seo' ), 'options' => array( '2-2' => 'H2', '2-3' => 'H2–H3', '2-4' => 'H2–H4' ) ),
						array( 'key' => 'ct_toc_title', 'type' => 'text', 'label' => __( 'Title (empty = automatic, translated)', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'Related posts', 'total-seo' ),
					'desc'   => __( 'Use [tseo_related] to place it yourself.', 'total-seo' ),
					'fields' => array(
						$yes( 'ct_related', __( 'Show related posts after the content', 'total-seo' ) ),
						array( 'key' => 'ct_related_count', 'type' => 'number', 'min' => 1, 'max' => 12, 'label' => __( 'How many', 'total-seo' ) ),
						array( 'key' => 'ct_related_by', 'type' => 'select', 'label' => __( 'Related by', 'total-seo' ), 'options' => array( 'both' => __( 'Categories and tags', 'total-seo' ), 'category' => __( 'Categories', 'total-seo' ), 'tag' => __( 'Tags', 'total-seo' ) ) ),
						array( 'key' => 'ct_related_title', 'type' => 'text', 'label' => __( 'Title (empty = automatic, translated)', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'Share buttons', 'total-seo' ),
					'desc'   => __( 'Plain links: no scripts, no trackers. Use [tseo_share] to place them yourself.', 'total-seo' ),
					'fields' => array(
						$yes( 'ct_share', __( 'Show share buttons', 'total-seo' ) ),
						array( 'key' => 'ct_share_pos', 'type' => 'select', 'label' => __( 'Position', 'total-seo' ), 'options' => array( 'after' => __( 'After the content', 'total-seo' ), 'before' => __( 'Before the content', 'total-seo' ), 'both' => __( 'Both', 'total-seo' ) ) ),
						array( 'key' => 'ct_share_nets', 'type' => 'multi', 'label' => __( 'Networks', 'total-seo' ), 'options' => array( 'facebook' => 'Facebook', 'x' => 'X', 'linkedin' => 'LinkedIn', 'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'pinterest' => 'Pinterest', 'reddit' => 'Reddit', 'email' => __( 'E-mail', 'total-seo' ), 'copy' => __( 'Copy link', 'total-seo' ) ) ),
					),
				),
				array(
					'title'  => __( 'Reading time and FAQ', 'total-seo' ),
					'desc'   => __( 'Reading time: [tseo_reading_time]. FAQ with structured data: [tseo_faq][tseo_q q="Question"]Answer[/tseo_q][/tseo_faq].', 'total-seo' ),
					'fields' => array(
						$yes( 'ct_readtime', __( 'Reading time', 'total-seo' ) ),
						$yes( 'ct_readtime_auto', __( 'Show it automatically before the content', 'total-seo' ) ),
						array( 'key' => 'ct_wpm', 'type' => 'number', 'min' => 100, 'max' => 400, 'label' => __( 'Words per minute', 'total-seo' ) ),
					),
				),
			),
		);
	}

	public function register(): void {
		add_action( 'admin_post_tseo_panel_save', array( $this, 'save' ) );
	}

	/* ------------------------------------------------------------ Rendering */

	public static function render( string $tab ): void {
		$schema = self::schema();
		if ( isset( $schema[ $tab ] ) ) {
			self::form( $tab, $schema[ $tab ] );
		}
		do_action( 'tseo_panel_after_' . $tab ); // Extra blocks an add-on draws under the form (scans, tools, status).
	}

	private static function form( string $tab, array $sections ): void {
		$s = Settings::all();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tseo_panel_save" /><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		wp_nonce_field( 'tseo_panel_save' );
		do_action( 'tseo_panel_before_' . $tab );
		foreach ( $sections as $sec ) {
			if ( ! empty( $sec['module'] ) && ! Settings::module_enabled( $sec['module'] ) ) {
				continue;
			}
			echo '<h2>' . esc_html( $sec['title'] ) . '</h2>';
			if ( ! empty( $sec['desc'] ) ) {
				echo '<p class="description">' . esc_html( $sec['desc'] ) . '</p>';
			}
			echo '<table class="form-table" role="presentation">';
			foreach ( $sec['fields'] as $f ) {
				self::field( $f, $s );
			}
			echo '</table>';
		}
		submit_button();
		echo '</form>';
	}

	private static function field( array $f, array $s ): void {
		$k    = $f['key'];
		$type = $f['type'];
		$v    = $s[ $k ] ?? '';
		$name = esc_attr( $k );
		if ( 'check' === $type ) {
			echo '<tr><th></th><td><label><input type="checkbox" name="' . $name . '" value="1"' . checked( ! empty( $v ), true, false ) . ' /> ' . esc_html( $f['label'] ) . '</label>';
		} else {
			echo '<tr><th><label for="f_' . $name . '">' . esc_html( $f['label'] ) . '</label></th><td>';
		}
		switch ( $type ) {
			case 'number':
				printf( '<input type="number" id="f_%1$s" class="small-text" name="%1$s" value="%2$s" min="%3$d" max="%4$d" />', $name, esc_attr( (string) $v ), (int) $f['min'], (int) $f['max'] );
				break;
			case 'select':
				echo '<select id="f_' . $name . '" name="' . $name . '">';
				foreach ( $f['options'] as $ov => $ol ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $ov ), selected( (string) $v, (string) $ov, false ), esc_html( $ol ) );
				}
				echo '</select>';
				break;
			case 'textarea':
			case 'html':
				printf( '<textarea id="f_%1$s" class="large-text code" rows="5" name="%1$s">%2$s</textarea>', $name, esc_textarea( (string) $v ) );
				break;
			case 'color':
				printf( '<input type="color" id="f_%1$s" name="%1$s" value="%2$s" />', $name, esc_attr( (string) $v ) );
				break;
			case 'password':
				printf( '<input type="password" id="f_%1$s" class="regular-text" name="%1$s" value="" autocomplete="new-password" placeholder="%2$s" />', $name, '' !== (string) $v ? '••••••••' : '' );
				break;
			case 'types':
				foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
					if ( 'attachment' === $pt->name ) {
						continue;
					}
					printf( '<label style="display:block"><input type="checkbox" name="%s[]" value="%s"%s /> %s</label>', $name, esc_attr( $pt->name ), checked( in_array( $pt->name, (array) $v, true ), true, false ), esc_html( $pt->labels->name ) );
				}
				break;
			case 'multi':
				foreach ( $f['options'] as $ov => $ol ) {
					printf( '<label style="display:block"><input type="checkbox" name="%s[]" value="%s"%s /> %s</label>', $name, esc_attr( (string) $ov ), checked( in_array( (string) $ov, (array) $v, true ), true, false ), esc_html( $ol ) );
				}
				break;
			case 'check':
				break;
			default: // text, url, slug.
				printf( '<input type="text" id="f_%1$s" class="regular-text" name="%1$s" value="%2$s" />', $name, esc_attr( (string) $v ) );
		}
		if ( ! empty( $f['help'] ) ) {
			echo '<p class="description">' . esc_html( $f['help'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/* --------------------------------------------------------------- Saving */

	public function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_panel_save' );
		$tab    = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		$schema = self::schema();
		if ( ! isset( $schema[ $tab ] ) ) {
			wp_die( esc_html__( 'Unknown request.', 'total-seo' ) );
		}
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is sanitized by type below.
		$s  = Settings::all();
		foreach ( $schema[ $tab ] as $sec ) {
			if ( ! empty( $sec['module'] ) && ! Settings::module_enabled( $sec['module'] ) ) {
				continue;
			}
			foreach ( $sec['fields'] as $f ) {
				$k = $f['key'];
				$r = $in[ $k ] ?? null;
				switch ( $f['type'] ) {
					case 'check':
						$s[ $k ] = empty( $r ) ? 0 : 1;
						break;
					case 'number':
						$s[ $k ] = max( (int) $f['min'], min( (int) $f['max'], (int) $r ) );
						break;
					case 'select':
						$s[ $k ] = is_string( $r ) && isset( $f['options'][ $r ] ) ? $r : (string) array_key_first( $f['options'] );
						break;
					case 'textarea':
						$s[ $k ] = is_string( $r ) ? sanitize_textarea_field( $r ) : '';
						break;
					case 'html':
						$s[ $k ] = is_string( $r ) ? wp_kses_post( $r ) : '';
						break;
					case 'color':
						$s[ $k ] = is_string( $r ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $r ) ? $r : (string) Settings::defaults()[ $k ];
						break;
					case 'url':
						$s[ $k ] = is_string( $r ) ? esc_url_raw( trim( $r ) ) : '';
						break;
					case 'slug':
						$s[ $k ] = is_string( $r ) ? trim( preg_replace( '/[^a-z0-9-]/', '', strtolower( $r ) ), '-' ) : '';
						break;
					case 'password':
						if ( is_string( $r ) && '' !== trim( $r ) ) {
							$s[ $k ] = trim( sanitize_text_field( $r ) );
						}
						break;
					case 'types':
						$ok      = array_keys( get_post_types( array( 'public' => true ) ) );
						$s[ $k ] = array_values( array_intersect( array_map( 'sanitize_key', (array) $r ), $ok ) );
						break;
					case 'multi':
						$s[ $k ] = array_values( array_intersect( array_map( 'sanitize_text_field', (array) $r ), array_map( 'strval', array_keys( $f['options'] ) ) ) );
						break;
					default:
						$s[ $k ] = is_string( $r ) ? sanitize_text_field( $r ) : '';
				}
			}
		}
		$s = (array) apply_filters( 'tseo_panel_save', $s, $tab ); // An add-on can derive values (tokens) or ask for a rewrite flush.
		Settings::save( $s );
		wp_safe_redirect( add_query_arg( array( 'page' => 'total-seo', 'tab' => $tab, 'tseo_msg' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
