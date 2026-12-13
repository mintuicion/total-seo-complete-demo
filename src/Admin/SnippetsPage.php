<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Snippets\Snippets;

defined( 'ABSPATH' ) || exit;

/** List, editor and switches for code snippets. Only for people who may edit unfiltered HTML. */
final class SnippetsPage {

	private const MAX = 100;

	public function register(): void {
		add_action( 'admin_post_tseo_snip_save', array( $this, 'save' ) );
		add_action( 'admin_post_tseo_snip_toggle', array( $this, 'toggle' ) );
		add_action( 'admin_post_tseo_snip_delete', array( $this, 'delete' ) );
	}

	private static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => 'total-seo', 'tab' => 'snippets' ), $args ), admin_url( 'admin.php' ) );
	}

	private static function labels(): array {
		return array(
			'type'  => array( 'php' => 'PHP', 'html' => 'HTML', 'js' => 'JavaScript', 'css' => 'CSS' ),
			'loc'   => array(
				'everywhere' => __( 'Run everywhere', 'total-seo' ),
				'frontend'   => __( 'Run on the public site only', 'total-seo' ),
				'admin'      => __( 'Run in the dashboard only', 'total-seo' ),
				'head'       => __( 'Header (before </head>)', 'total-seo' ),
				'body'       => __( 'Right after <body>', 'total-seo' ),
				'footer'     => __( 'Footer (before </body>)', 'total-seo' ),
				'shortcode'  => __( 'Shortcode [tseo_snippet id="…"]', 'total-seo' ),
			),
			'scope' => array(
				'all'    => __( 'Everywhere', 'total-seo' ),
				'front'  => __( 'Front page only', 'total-seo' ),
				'single' => __( 'Single posts and pages only', 'total-seo' ),
				'out'    => __( 'Visitors who are not logged in', 'total-seo' ),
				'in'     => __( 'Logged-in users only', 'total-seo' ),
			),
		);
	}

	public static function render(): void {
		if ( ! self::allowed() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Snippets can only be managed by administrators who are allowed to edit unfiltered HTML.', 'total-seo' ) . '</p></div>';
			return;
		}
		$L    = self::labels();
		$list = Snippets::all();
		$edit = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : -1; // phpcs:ignore WordPress.Security.NonceVerification
		$cur  = $edit > 0 && isset( $list[ $edit ] ) ? $list[ $edit ] : array( 'id' => 0, 'title' => '', 'type' => 'php', 'loc' => 'everywhere', 'scope' => 'all', 'order' => 10, 'code' => '', 'note' => '', 'active' => 0, 'err' => '' );

		if ( defined( 'TSEO_SNIPPETS_OFF' ) && TSEO_SNIPPETS_OFF ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'TSEO_SNIPPETS_OFF is defined in wp-config.php: no snippet runs.', 'total-seo' ) . '</p></div>';
		}
		echo '<p class="description" style="max-width:800px">' . esc_html__( 'PHP is checked for syntax before it can be switched on, runs inside a safety net, and a snippet that causes an error is switched off automatically. If you ever lock yourself out, add define( \'TSEO_SNIPPETS_OFF\', true ); to wp-config.php to stop all snippets. Only add code you understand and trust.', 'total-seo' ) . '</p>';

		echo '<h2>' . esc_html__( 'Your snippets', 'total-seo' ) . '</h2>';
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'Nothing yet.', 'total-seo' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><th>' . esc_html__( 'Type', 'total-seo' ) . '</th><th>' . esc_html__( 'Where', 'total-seo' ) . '</th><th>' . esc_html__( 'Status', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $list as $id => $s ) {
				$on = ! empty( $s['active'] );
				echo '<tr><td><strong>' . esc_html( (string) $s['title'] ) . '</strong>' . ( ! empty( $s['err'] ) ? '<br /><span style="color:#b32d2e">' . esc_html( (string) $s['err'] ) . '</span>' : '' ) . '</td>';
				echo '<td>' . esc_html( $L['type'][ $s['type'] ] ?? '' ) . '</td><td>' . esc_html( $L['loc'][ $s['loc'] ] ?? '' ) . ( 'shortcode' === $s['loc'] ? ' <code>[tseo_snippet id="' . (int) $id . '"]</code>' : '' ) . '</td>';
				echo '<td>' . ( $on ? '<span style="color:#1a7f37">' . esc_html__( 'On', 'total-seo' ) . '</span>' : esc_html__( 'Off', 'total-seo' ) ) . '</td><td>';
				echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tseo_snip_toggle&id=' . (int) $id ), 'tseo_snip_' . (int) $id ) ) . '">' . esc_html( $on ? __( 'Turn off', 'total-seo' ) : __( 'Turn on', 'total-seo' ) ) . '</a> ';
				echo '<a class="button" href="' . esc_url( self::url( array( 'edit' => (int) $id ) ) ) . '">' . esc_html__( 'Edit', 'total-seo' ) . '</a> ';
				echo '<a class="button" onclick="return confirm(\'' . esc_js( __( 'Delete this snippet?', 'total-seo' ) ) . '\')" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tseo_snip_delete&id=' . (int) $id ), 'tseo_snip_' . (int) $id ) ) . '">' . esc_html__( 'Delete', 'total-seo' ) . '</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html( $cur['id'] ? __( 'Edit snippet', 'total-seo' ) : __( 'Add snippet', 'total-seo' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_snip_save" /><input type="hidden" name="id" value="' . (int) $cur['id'] . '" />';
		wp_nonce_field( 'tseo_snip_save' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><td><input type="text" name="title" class="regular-text" value="' . esc_attr( (string) $cur['title'] ) . '" /></td></tr>';
		echo '<tr><th>' . esc_html__( 'Type', 'total-seo' ) . '</th><td><select name="type" id="tseo-snip-type">';
		foreach ( $L['type'] as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur['type'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> <select name="loc" id="tseo-snip-loc">';
		foreach ( $L['loc'] as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur['loc'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> <select name="scope">';
		foreach ( $L['scope'] as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur['scope'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'The last choice (who sees it) applies to header, footer and body snippets.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Code', 'total-seo' ) . '</th><td><textarea name="code" id="tseo-snip-code" rows="16" class="large-text code" spellcheck="false">' . esc_textarea( (string) $cur['code'] ) . '</textarea><p class="description">' . esc_html__( 'PHP: write it without the opening <?php tag.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Order', 'total-seo' ) . '</th><td><input type="number" name="order" value="' . (int) $cur['order'] . '" min="1" max="999" /> <span class="description">' . esc_html__( 'Lower numbers run first.', 'total-seo' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'Note', 'total-seo' ) . '</th><td><input type="text" name="note" class="large-text" value="' . esc_attr( (string) $cur['note'] ) . '" /></td></tr>';
		echo '<tr><th>' . esc_html__( 'Status', 'total-seo' ) . '</th><td><label><input type="checkbox" name="active" value="1"' . checked( ! empty( $cur['active'] ), true, false ) . ' /> ' . esc_html__( 'Turn on', 'total-seo' ) . '</label></td></tr>';
		echo '</table>';
		submit_button( __( 'Save snippet', 'total-seo' ) );
		echo '</form>';
		$locs = wp_json_encode( Snippets::LOCS );
		echo '<script>(function(){var t=document.getElementById("tseo-snip-type"),l=document.getElementById("tseo-snip-loc"),m=' . $locs . ';function f(){var ok=m[t.value]||[];Array.prototype.forEach.call(l.options,function(o){o.hidden=o.disabled=ok.indexOf(o.value)<0});if(ok.indexOf(l.value)<0){l.value=ok[0]}}t.addEventListener("change",f);f()})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( function_exists( 'wp_enqueue_code_editor' ) ) {
			$settings = wp_enqueue_code_editor( array( 'type' => 'application/x-httpd-php' ) );
			if ( $settings ) {
				wp_add_inline_script( 'code-editor', 'jQuery(function(){var e=document.getElementById("tseo-snip-code");if(e){var s=' . wp_json_encode( $settings ) . ';var ed=wp.codeEditor.initialize(e,s);var t=document.getElementById("tseo-snip-type");var modes={php:"application/x-httpd-php",html:"text/html",js:"text/javascript",css:"text/css"};t.addEventListener("change",function(){ed.codemirror.setOption("mode",modes[t.value])});ed.codemirror.setOption("mode",modes[t.value])}});' );
			}
		}
	}

	private function guard( string $nonce_action ): void {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	public function save(): void {
		$this->guard( 'tseo_snip_save' );
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$list = Snippets::all();
		$id   = (int) ( $in['id'] ?? 0 );
		if ( ! $id ) {
			if ( count( $list ) >= self::MAX ) {
				wp_safe_redirect( self::url( array( 'tseo_msg' => 'snip_max' ) ) );
				exit;
			}
			$id = $list ? max( array_keys( $list ) ) + 1 : 1;
		}
		$type = isset( $in['type'] ) && in_array( $in['type'], Snippets::TYPES, true ) ? $in['type'] : 'php';
		$loc  = isset( $in['loc'] ) && is_string( $in['loc'] ) && in_array( $in['loc'], Snippets::LOCS[ $type ], true ) ? $in['loc'] : Snippets::LOCS[ $type ][0];
		$code = isset( $in['code'] ) && is_string( $in['code'] ) ? mb_substr( str_replace( "\r\n", "\n", $in['code'] ), 0, 100000 ) : '';
		$err  = '';
		if ( 'php' === $type ) {
			$code = Snippets::clean_php( $code );
			$err  = Snippets::lint( $code );
		}
		$active = ! empty( $in['active'] ) && '' !== trim( $code ) && '' === $err ? 1 : 0;
		$list[ $id ] = array(
			'id'      => $id,
			'title'   => mb_substr( sanitize_text_field( (string) ( $in['title'] ?? '' ) ), 0, 120 ) ?: __( 'Untitled', 'total-seo' ),
			'type'    => $type,
			'loc'     => $loc,
			'scope'   => isset( $in['scope'] ) && in_array( $in['scope'], Snippets::SCOPES, true ) ? $in['scope'] : 'all',
			'order'   => max( 1, min( 999, (int) ( $in['order'] ?? 10 ) ) ),
			'code'    => $code,
			'note'    => mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 300 ),
			'active'  => $active,
			'err'     => $err,
			'updated' => time(),
		);
		Snippets::save_all( $list );
		wp_safe_redirect( self::url( array( 'tseo_msg' => '' === $err ? 'saved' : 'snip_err' ) ) );
		exit;
	}

	public function toggle(): void {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$this->guard( 'tseo_snip_' . $id );
		$list = Snippets::all();
		if ( isset( $list[ $id ] ) ) {
			$on  = empty( $list[ $id ]['active'] );
			$err = $on && 'php' === $list[ $id ]['type'] ? Snippets::lint( Snippets::clean_php( (string) $list[ $id ]['code'] ) ) : '';
			$list[ $id ]['active'] = $on && '' === $err ? 1 : 0;
			$list[ $id ]['err']    = $err;
			Snippets::save_all( $list );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public function delete(): void {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$this->guard( 'tseo_snip_' . $id );
		$list = Snippets::all();
		unset( $list[ $id ] );
		Snippets::save_all( $list );
		wp_safe_redirect( self::url() );
		exit;
	}
}
