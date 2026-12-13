<?php
namespace TotalSEO\Modules\Metabox;

defined( 'ABSPATH' ) || exit;

/** SEO fields on the edit screen of categories, tags and other public taxonomies (stored as term meta). */
final class TermFields {

	private const KEYS = array( 'focuskw' => 60, 'title' => 120, 'desc' => 320 );

	public function register(): void {
		add_action( 'admin_init', array( $this, 'hooks' ) );
		add_action( 'edited_term', array( $this, 'save' ), 10, 3 );
	}

	public function hooks(): void {
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			add_action( $tax . '_edit_form_fields', array( $this, 'render' ), 20, 2 );
		}
	}

	public function render( \WP_Term $term, string $taxonomy ): void {
		$m = static fn( string $k ): string => (string) get_term_meta( $term->term_id, '_tseo_' . $k, true );
		wp_nonce_field( 'tseo_term_' . $term->term_id, 'tseo_term_nonce' );
		echo '<tr class="form-field"><th scope="row"><strong>Total SEO</strong></th><td></td></tr>';
		$rows = array(
			'focuskw' => array( __( 'Focus keyword', 'total-seo' ), 'text' ),
			'title'   => array( __( 'SEO title', 'total-seo' ), 'text' ),
			'desc'    => array( __( 'Meta description', 'total-seo' ), 'textarea' ),
		);
		foreach ( $rows as $k => $r ) {
			echo '<tr class="form-field"><th scope="row"><label for="tseo_t_' . esc_attr( $k ) . '">' . esc_html( $r[0] ) . '</label></th><td>';
			if ( 'textarea' === $r[1] ) {
				echo '<textarea name="tseo_t[' . esc_attr( $k ) . ']" id="tseo_t_' . esc_attr( $k ) . '" rows="3">' . esc_textarea( $m( $k ) ) . '</textarea>';
			} else {
				echo '<input type="text" name="tseo_t[' . esc_attr( $k ) . ']" id="tseo_t_' . esc_attr( $k ) . '" value="' . esc_attr( $m( $k ) ) . '" />';
			}
			echo '</td></tr>';
		}
		$ni = $m( 'noindex' );
		echo '<tr class="form-field"><th scope="row"><label for="tseo_t_noindex">' . esc_html__( 'Search engines', 'total-seo' ) . '</label></th><td><select name="tseo_t[noindex]" id="tseo_t_noindex">'
			. '<option value=""' . selected( $ni, '', false ) . '>' . esc_html__( 'Default', 'total-seo' ) . '</option>'
			. '<option value="1"' . selected( $ni, '1', false ) . '>' . esc_html__( 'Do not index', 'total-seo' ) . '</option>'
			. '<option value="0"' . selected( $ni, '0', false ) . '>' . esc_html__( 'Index', 'total-seo' ) . '</option></select>'
			. '<p class="description">' . esc_html__( 'Empty fields are filled in by the AI autopilot if it is on. Variables such as %%term%% work in the title.', 'total-seo' ) . '</p></td></tr>';
	}

	public function save( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( ! isset( $_POST['tseo_term_nonce'], $_POST['tseo_t'] ) || ! is_array( $_POST['tseo_t'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tseo_term_nonce'] ) ), 'tseo_term_' . $term_id ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$in = wp_unslash( $_POST['tseo_t'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( self::KEYS as $k => $max ) {
			$v = isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? mb_substr( sanitize_text_field( $in[ $k ] ), 0, $max ) : '';
			'' === $v ? delete_term_meta( $term_id, '_tseo_' . $k ) : update_term_meta( $term_id, '_tseo_' . $k, $v );
		}
		$ni = isset( $in['noindex'] ) && is_string( $in['noindex'] ) ? $in['noindex'] : '';
		in_array( $ni, array( '0', '1' ), true ) ? update_term_meta( $term_id, '_tseo_noindex', $ni ) : delete_term_meta( $term_id, '_tseo_noindex' );
	}
}
