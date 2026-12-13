<?php
namespace TotalSEO\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Small form helpers shared by the core screens and the add-ons' screens.
 */
final class Ui {

	public static function form_open( string $tab ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tseo_save" /><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		wp_nonce_field( 'tseo_save' );
	}

	public static function form_close(): void {
		submit_button();
		echo '</form>';
	}

	public static function checkbox( string $name, bool $checked, string $label, string $value = '1' ): void {
		printf(
			'<label style="display:block;margin:2px 0"><input type="checkbox" name="%s" value="%s"%s /> %s</label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}

	public static function text( string $name, string $value, string $class = 'large-text' ): void {
		printf( '<input type="text" class="%s" name="%s" value="%s" />', esc_attr( $class ), esc_attr( $name ), esc_attr( $value ) );
	}
}
