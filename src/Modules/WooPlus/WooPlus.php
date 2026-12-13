<?php
namespace TotalSEO\Modules\WooPlus;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Checkout field switches, "Buy now", hidden prices and numbered PDF invoices. Active only with WooCommerce. */
final class WooPlus {

	public function register(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$s = Settings::all();
		if ( ! empty( $s['wp_remove'] ) || ! empty( $s['wp_phone_optional'] ) ) {
			add_filter( 'woocommerce_checkout_fields', array( $this, 'fields' ), 99 );
			if ( in_array( 'order_comments', (array) $s['wp_remove'], true ) ) {
				add_filter( 'woocommerce_enable_order_notes_field', '__return_false' );
			}
		}
		if ( ! empty( $s['wp_strip_product'] ) || ! empty( $s['wp_strip_cat'] ) || ! empty( $s['wp_strip_tag'] ) || ! empty( $s['wp_strip_brand'] ) ) {
			( new UrlBase() )->register();
		}
		if ( '' !== (string) $s['wp_taxid'] ) {
			( new TaxIdFields() )->register();
		}
		if ( ! empty( $s['wp_buynow'] ) ) {
			add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'buy_now' ) );
			add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect' ), 20 );
		}
		if ( ! empty( $s['wp_hide_price'] ) && ! is_admin() ) {
			add_action( 'wp', array( $this, 'maybe_hide_prices' ) );
		}
		if ( ! empty( $s['wp_inv'] ) ) {
			add_action( 'woocommerce_order_status_completed', array( $this, 'number_invoice' ), 20 );
			add_filter( 'woocommerce_email_attachments', array( $this, 'attach' ), 10, 3 );
			add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'account_action' ), 10, 2 );
			add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'admin_link' ) );
			add_action( 'admin_post_tseo_invoice', array( $this, 'download' ) );
		}
	}

	/* ----------------------------------------------------------- Checkout */

	public function fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		foreach ( (array) Settings::get( 'wp_remove', array() ) as $f ) {
			foreach ( array( 'billing', 'shipping', 'order', 'account' ) as $grp ) {
				unset( $fields[ $grp ][ $f ] );
				unset( $fields[ $grp ][ str_replace( 'billing_', 'shipping_', (string) $f ) ] );
			}
		}
		if ( Settings::get( 'wp_phone_optional' ) && isset( $fields['billing']['billing_phone'] ) ) {
			$fields['billing']['billing_phone']['required'] = false;
		}
		return $fields;
	}

	public function buy_now(): void {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->is_purchasable() || ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return;
		}
		echo '<button type="submit" name="add-to-cart" value="' . esc_attr( (string) $product->get_id() ) . '" formaction="' . esc_url( add_query_arg( 'tseo_buy_now', '1', (string) get_permalink( $product->get_id() ) ) ) . '" class="button alt tseo-buy-now" style="margin-left:8px">' . esc_html__( 'Buy now', 'total-seo' ) . '</button>';
	}

	public function redirect( $url ) {
		return isset( $_GET['tseo_buy_now'] ) ? wc_get_checkout_url() : $url; // phpcs:ignore WordPress.Security.NonceVerification -- only changes where the visitor lands.
	}

	/* -------------------------------------------------------------- Prices */

	public function maybe_hide_prices(): void {
		if ( is_user_logged_in() ) {
			return;
		}
		add_filter( 'woocommerce_get_price_html', array( $this, 'price_text' ), 99 );
		add_filter( 'woocommerce_is_purchasable', '__return_false', 99 );
		add_filter( 'woocommerce_available_variation', static function ( $v ) {
			if ( is_array( $v ) ) {
				$v['price_html'] = '';
				$v['is_purchasable'] = false;
			}
			return $v;
		}, 99 );
	}

	public function price_text(): string {
		$t = '' !== trim( (string) Settings::get( 'wp_hide_text' ) ) ? esc_html( (string) Settings::get( 'wp_hide_text' ) ) : '<a href="' . esc_url( wp_login_url() ) . '">' . esc_html__( 'Log in to see the price', 'total-seo' ) . '</a>';
		return '<span class="tseo-hidden-price">' . $t . '</span>';
	}

	/* ------------------------------------------------------------ Invoices */

	/** Gives the order its number, date and a copy of your business details, once. */
	public function number_invoice( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_tseo_inv_no' ) ) {
			return;
		}
		$lock = 'tseo_inv_lock';
		if ( get_transient( $lock ) ) {
			usleep( 300000 ); // Another order is taking its number at this moment.
		}
		set_transient( $lock, 1, 10 );
		$next = (int) get_option( 'tseo_inv_next', 0 );
		$next = $next > 0 ? $next : max( 1, (int) Settings::get( 'wp_inv_start' ) );
		update_option( 'tseo_inv_next', $next + 1, false );
		delete_transient( $lock );
		$order->update_meta_data( '_tseo_inv_no', (string) Settings::get( 'wp_inv_prefix' ) . str_pad( (string) $next, 6, '0', STR_PAD_LEFT ) );
		$order->update_meta_data( '_tseo_inv_date', wp_date( 'Y-m-d' ) );
		$order->update_meta_data( '_tseo_inv_issuer', (string) Settings::get( 'wp_inv_issuer' ) );
		$order->save();
	}

	private static function money( $amount, \WC_Order $o ): string {
		$sym = html_entity_decode( get_woocommerce_currency_symbol( $o->get_currency() ), ENT_QUOTES, 'UTF-8' );
		$n   = number_format( (float) $amount, wc_get_price_decimals(), wc_get_price_decimal_separator(), wc_get_price_thousand_separator() );
		return 'left' === get_option( 'woocommerce_currency_pos' ) || 'left_space' === get_option( 'woocommerce_currency_pos' ) ? $sym . $n : $n . ' ' . $sym;
	}

	public static function pdf( \WC_Order $o ): string {
		$issuer = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $o->get_meta( '_tseo_inv_issuer' ) ?: Settings::get( 'wp_inv_issuer' ) ) ) ?: array() ) ) );
		$issuer = $issuer ? $issuer : array( (string) get_bloginfo( 'name' ) );
		list( $tx_type, $tx_id ) = TaxIdFields::of( $o );
		$cust   = array_values( array_filter( array( trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ), $o->get_billing_company(), '' !== $tx_id ? TaxIdFields::label( $tx_type ) . ': ' . $tx_id : '', $o->get_billing_address_1(), $o->get_billing_address_2(), trim( $o->get_billing_postcode() . ' ' . $o->get_billing_city() ), $o->get_billing_country() ? ( WC()->countries->countries[ $o->get_billing_country() ] ?? '' ) : '', $o->get_billing_email() ) ) );
		$items  = array();
		foreach ( $o->get_items() as $it ) {
			$qty     = max( 1, (int) $it->get_quantity() );
			$items[] = array( $it->get_name(), (string) $qty, self::money( (float) $it->get_total() / $qty, $o ), self::money( (float) $it->get_total(), $o ) );
		}
		foreach ( $o->get_items( 'shipping' ) as $sh ) {
			$items[] = array( $sh->get_name(), '1', self::money( (float) $sh->get_total(), $o ), self::money( (float) $sh->get_total(), $o ) );
		}
		foreach ( $o->get_items( 'fee' ) as $fee ) {
			$items[] = array( $fee->get_name(), '1', self::money( (float) $fee->get_total(), $o ), self::money( (float) $fee->get_total(), $o ) );
		}
		$base   = (float) $o->get_total() - (float) $o->get_total_tax();
		$totals = array( array( __( 'Subtotal', 'total-seo' ), self::money( $base, $o ) ) );
		foreach ( $o->get_tax_totals() as $t ) {
			$totals[] = array( $t->label, self::money( (float) $t->amount, $o ) );
		}
		$totals[] = array( __( 'Total', 'total-seo' ), self::money( (float) $o->get_total(), $o ) );
		return Invoice::build(
			array(
				'issuer'   => $issuer,
				'number'   => (string) $o->get_meta( '_tseo_inv_no' ),
				'date'     => (string) $o->get_meta( '_tseo_inv_date' ),
				'customer' => $cust,
				'items'    => $items,
				'totals'   => $totals,
				'footer'   => (string) Settings::get( 'wp_inv_footer' ),
				'labels'   => array(
					'invoice'     => __( 'Invoice', 'total-seo' ),
					'number'      => __( 'No.', 'total-seo' ),
					'date'        => __( 'Date', 'total-seo' ),
					'bill_to'     => __( 'Bill to', 'total-seo' ),
					'description' => __( 'Description', 'total-seo' ),
					'qty'         => __( 'Qty', 'total-seo' ),
					'unit'        => __( 'Unit price', 'total-seo' ),
					'total'       => __( 'Total', 'total-seo' ),
				),
			)
		);
	}

	public function attach( $attachments, $email_id, $order ) {
		if ( 'customer_completed_order' !== $email_id || ! Settings::get( 'wp_inv_attach' ) || ! $order instanceof \WC_Order ) {
			return $attachments;
		}
		if ( ! $order->get_meta( '_tseo_inv_no' ) ) {
			$this->number_invoice( $order->get_id() );
			$order = wc_get_order( $order->get_id() );
		}
		$file = trailingslashit( get_temp_dir() ) . 'invoice-' . sanitize_file_name( (string) $order->get_meta( '_tseo_inv_no' ) ) . '.pdf';
		if ( false !== file_put_contents( $file, self::pdf( $order ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$attachments   = (array) $attachments;
			$attachments[] = $file;
			add_action( 'shutdown', static function () use ( $file ): void {
				wp_delete_file( $file );
			} );
		}
		return $attachments;
	}

	private static function link( \WC_Order $o ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'tseo_invoice', 'order' => $o->get_id() ), admin_url( 'admin-post.php' ) ), 'tseo_invoice_' . $o->get_id() );
	}

	public function account_action( $actions, $order ) {
		if ( $order instanceof \WC_Order && $order->has_status( 'completed' ) && is_array( $actions ) ) {
			if ( ! $order->get_meta( '_tseo_inv_no' ) ) {
				$this->number_invoice( $order->get_id() );
			}
			$actions['tseo_invoice'] = array( 'url' => self::link( $order ), 'name' => __( 'Invoice', 'total-seo' ) );
		}
		return $actions;
	}

	public function admin_link( $order ): void {
		if ( $order instanceof \WC_Order && $order->has_status( array( 'completed', 'processing' ) ) ) {
			echo '<p class="form-field form-field-wide"><a class="button" href="' . esc_url( self::link( $order ) ) . '">' . esc_html__( 'Download invoice (PDF)', 'total-seo' ) . '</a></p>';
		}
	}

	public function download(): void {
		$id = isset( $_GET['order'] ) ? (int) $_GET['order'] : 0;
		check_admin_referer( 'tseo_invoice_' . $id );
		$o = wc_get_order( $id );
		if ( ! $o || ! is_user_logged_in() || ( ! current_user_can( 'manage_woocommerce' ) && (int) $o->get_user_id() !== get_current_user_id() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		if ( ! $o->get_meta( '_tseo_inv_no' ) ) {
			$this->number_invoice( $id );
			$o = wc_get_order( $id );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'invoice-' . $o->get_meta( '_tseo_inv_no' ) ) . '.pdf"' );
		echo self::pdf( $o); // phpcs:ignore WordPress.Security.EscapeOutput -- binary PDF.
		exit;
	}
}
