<?php
namespace TotalSEO\Modules\Tools;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Shop events for Meta (Pixel), Google Analytics 4 and Google Ads: view product, add to cart, checkout, purchase. */
final class WooEvents {

	const SESSION = 'tseo_atc';

	public static function register_cart_hooks(): void {
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'remember' ), 10, 6 );
	}

	/** An add to cart that reloads the page (no AJAX): keep it until the next page prints it. */
	public static function remember( $key, $product_id, $qty, $variation_id = 0 ): void {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ! empty( $_GET['wc-ajax'] ) || ! function_exists( 'WC' ) || ! WC()->session ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$list   = (array) WC()->session->get( self::SESSION, array() );
		$list[] = array( (int) ( $variation_id ?: $product_id ), max( 1, (int) $qty ) );
		WC()->session->set( self::SESSION, array_slice( $list, -10 ) );
	}

	private static function item( \WC_Product $p, int $qty = 1 ): array {
		return array( 'item_id' => (string) $p->get_id(), 'item_name' => wp_strip_all_tags( $p->get_name() ), 'price' => (float) wc_get_price_to_display( $p ), 'quantity' => $qty );
	}

	/** Event objects for the page being shown. Each has the Meta, GA4 and optional Ads form. */
	public static function events(): array {
		$ev  = array();
		$cur = get_woocommerce_currency();
		if ( function_exists( 'is_product' ) && is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			if ( $p ) {
				$val  = (float) wc_get_price_to_display( $p );
				$ev[] = array( 'fb' => array( 'ViewContent', array( 'content_ids' => array( (string) $p->get_id() ), 'content_type' => 'product', 'content_name' => wp_strip_all_tags( $p->get_name() ), 'value' => $val, 'currency' => $cur ) ), 'ga' => array( 'view_item', array( 'currency' => $cur, 'value' => $val, 'items' => array( self::item( $p ) ) ) ) );
			}
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			$pending = (array) WC()->session->get( self::SESSION, array() );
			if ( $pending ) {
				WC()->session->set( self::SESSION, array() );
			}
			foreach ( $pending as $row ) {
				$p = wc_get_product( (int) $row[0] );
				if ( $p ) {
					$val  = (float) wc_get_price_to_display( $p ) * (int) $row[1];
					$ev[] = array( 'fb' => array( 'AddToCart', array( 'content_ids' => array( (string) $p->get_id() ), 'content_type' => 'product', 'value' => $val, 'currency' => $cur ) ), 'ga' => array( 'add_to_cart', array( 'currency' => $cur, 'value' => $val, 'items' => array( self::item( $p, (int) $row[1] ) ) ) ) );
				}
			}
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && WC()->cart && ! WC()->cart->is_empty() ) {
			$items = array();
			$ids   = array();
			foreach ( array_slice( WC()->cart->get_cart(), 0, 30 ) as $it ) {
				$p = $it['data'] ?? null;
				if ( $p instanceof \WC_Product ) {
					$items[] = self::item( $p, (int) $it['quantity'] );
					$ids[]   = (string) $p->get_id();
				}
			}
			$val  = (float) WC()->cart->get_cart_contents_total();
			$ev[] = array( 'fb' => array( 'InitiateCheckout', array( 'content_ids' => $ids, 'content_type' => 'product', 'num_items' => (int) WC()->cart->get_cart_contents_count(), 'value' => $val, 'currency' => $cur ) ), 'ga' => array( 'begin_checkout', array( 'currency' => $cur, 'value' => $val, 'items' => $items ) ) );
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
			$id  = absint( get_query_var( 'order-received' ) );
			$key = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the order key is the credential.
			$o   = $id ? wc_get_order( $id ) : null;
			if ( $o && $key && hash_equals( (string) $o->get_order_key(), (string) $key ) && ! $o->get_meta( '_tseo_tracked' ) ) {
				$items = array();
				$ids   = array();
				foreach ( array_slice( $o->get_items(), 0, 30 ) as $it ) {
					$p = $it instanceof \WC_Order_Item_Product ? $it->get_product() : null;
					if ( $p ) {
						$items[] = self::item( $p, (int) $it->get_quantity() );
						$ids[]   = (string) $p->get_id();
					}
				}
				$total = (float) $o->get_total();
				$e     = array(
					'fb' => array( 'Purchase', array( 'content_ids' => $ids, 'content_type' => 'product', 'num_items' => count( $ids ), 'value' => $total, 'currency' => $o->get_currency() ) ),
					'ga' => array( 'purchase', array( 'transaction_id' => (string) $o->get_order_number(), 'currency' => $o->get_currency(), 'value' => $total, 'tax' => (float) $o->get_total_tax(), 'shipping' => (float) $o->get_shipping_total(), 'items' => $items ) ),
				);
				$ads   = strtoupper( trim( (string) Settings::get( 'track_ads' ) ) );
				$label = trim( (string) Settings::get( 'track_ads_label' ) );
				if ( preg_match( '/^AW-\d{6,14}$/', $ads ) && preg_match( '/^[A-Za-z0-9_\-]{6,40}$/', $label ) ) {
					$e['ads'] = array( 'conversion', array( 'send_to' => $ads . '/' . $label, 'value' => $total, 'currency' => $o->get_currency(), 'transaction_id' => (string) $o->get_order_number() ) );
				}
				$e['dl'] = array( 'event' => 'purchase', 'ecommerce' => array( 'transaction_id' => (string) $o->get_order_number(), 'value' => $total, 'currency' => $o->get_currency(), 'items' => $items ) );
				$ev[]    = $e;
				$o->update_meta_data( '_tseo_tracked', 1 ); // A reload of the thank-you page must not count twice.
				$o->save();
			}
		}
		return $ev;
	}

	public static function script(): string {
		$ev = self::events();
		$js = '';
		if ( $ev ) {
			$js .= 'var E=' . wp_json_encode( $ev ) . ';E.forEach(function(e){window.tseoEvent&&window.tseoEvent(e)});';
		}
		$js .= 'window.jQuery&&jQuery(document.body).on("added_to_cart",function(e,f,h,b){var id=b&&b.data?String(b.data("product_id")||""):"";if(!id||!window.tseoEvent)return;var q=+b.data("quantity")||1;window.tseoEvent({fb:["AddToCart",{content_ids:[id],content_type:"product"}],ga:["add_to_cart",{items:[{item_id:id,quantity:q}]}]})});';
		return '(function(){' . $js . '})();';
	}
}
