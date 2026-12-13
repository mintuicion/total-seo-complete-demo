<?php
namespace TotalSEO\Modules\Duplicate;

defined( 'ABSPATH' ) || exit;

/** "Duplicate" link in the lists of posts, pages and custom post types. Loaded in the admin only. */
final class Duplicate {

	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'post_row_actions', array( $this, 'link' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'link' ), 10, 2 );
		add_action( 'admin_post_tseo_duplicate', array( $this, 'handle' ) );
	}

	public function link( $actions, $post ) {
		$type = get_post_type_object( $post->post_type );
		if ( $type && current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->create_posts ) ) {
			$url                  = wp_nonce_url( admin_url( 'admin-post.php?action=tseo_duplicate&post=' . (int) $post->ID ), 'tseo_duplicate_' . $post->ID );
			$actions['tseo_dup'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'total-seo' ) . '</a>';
		}
		return $actions;
	}

	public function handle(): void {
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		check_admin_referer( 'tseo_duplicate_' . $id );
		$src  = get_post( $id );
		$type = $src ? get_post_type_object( $src->post_type ) : null;
		if ( ! $src || ! $type || ! current_user_can( 'edit_post', $id ) || ! current_user_can( $type->cap->create_posts ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		$new = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $src->post_type,
					/* translators: %s: original title */
					'post_title'     => sprintf( __( '%s (copy)', 'total-seo' ), $src->post_title ),
					'post_content'   => $src->post_content,
					'post_excerpt'   => $src->post_excerpt,
					'post_status'    => 'draft',
					'post_author'    => get_current_user_id(),
					'post_parent'    => $src->post_parent,
					'menu_order'     => $src->menu_order,
					'comment_status' => $src->comment_status,
					'ping_status'    => $src->ping_status,
					'post_password'  => $src->post_password,
				)
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			wp_die( esc_html( $new->get_error_message() ) );
		}
		foreach ( get_object_taxonomies( $src->post_type ) as $tax ) {
			wp_set_object_terms( $new, wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) ), $tax );
		}
		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_status', '_wp_trash_meta_time', '_sku', '_tseo_seen' );
		foreach ( (array) get_post_meta( $id ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $v ) {
				add_post_meta( $new, $key, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
		wp_safe_redirect( (string) get_edit_post_link( $new, 'raw' ) );
		exit;
	}
}
