<?php
namespace TotalSEO\Modules\Woo;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce adaptation. Does nothing unless WooCommerce is active:
 * Product schema with offers and ratings, product Open Graph tags,
 * noindex for cart/checkout/account, and those pages out of sitemap and llms.txt.
 */
final class Woo {

	public function register(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'tseo_schema_default_items', array( $this, 'product_schema' ), 10, 2 );
		add_filter( 'tseo_sitemap_excluded_ids', array( $this, 'excluded_ids' ) );
		add_filter( 'tseo_og_type', array( $this, 'og_type' ), 10, 2 );

		if ( ! is_admin() ) {
			add_filter( 'wp_robots', array( $this, 'robots' ), 30 );
			add_action( 'wp_head', array( $this, 'og_product_tags' ), 2 );
		}
	}

	/** @return int[] Cart, checkout and account pages. */
	public function excluded_ids( array $ids ): array {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = (int) wc_get_page_id( $page );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	public function robots( array $robots ): array {
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}

	public function og_type( string $type, ?\WP_Post $post ): string {
		return $post && 'product' === $post->post_type ? 'product' : $type;
	}

	private function product( ?\WP_Post $post ): ?\WC_Product {
		if ( ! $post || 'product' !== $post->post_type ) {
			return null;
		}
		$product = wc_get_product( $post->ID );
		return $product instanceof \WC_Product ? $product : null;
	}

	private static function availability( \WC_Product $product ): string {
		if ( $product->is_on_backorder() ) {
			return 'https://schema.org/BackOrder';
		}
		return $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
	}

	public function og_product_tags(): void {
		$post    = is_singular( 'product' ) ? get_queried_object() : null;
		$product = $post instanceof \WP_Post ? $this->product( $post ) : null;
		if ( ! $product || '' === (string) $product->get_price() ) {
			return;
		}
		echo '<meta property="product:price:amount" content="' . esc_attr( wc_format_decimal( $product->get_price(), wc_get_price_decimals() ) ) . '" />' . "\n";
		echo '<meta property="product:price:currency" content="' . esc_attr( get_woocommerce_currency() ) . '" />' . "\n";
		echo '<meta property="product:availability" content="' . esc_attr( $product->is_in_stock() ? 'instock' : 'oos' ) . '" />' . "\n";
	}

	/**
	 * Default Product item for products (used when the product has no custom schema items).
	 *
	 * @param array<int,array> $items
	 */
	public function product_schema( array $items, \WP_Post $post ): array {
		$product = $this->product( $post );
		if ( ! $product ) {
			return $items;
		}
		// Respect a different type chosen for products in the Schema settings.
		if ( $items && 'Product' !== ( $items[0]['@type'] ?? '' ) ) {
			return $items;
		}
		$url   = (string) get_permalink( $post );
		$node  = array(
			'@type'       => 'Product',
			'name'        => '%%title%%',
			'description' => '%%excerpt%%',
			'image'       => '%%image%%',
			'url'         => '%%url%%',
			'sku'         => $product->get_sku(),
		);

		$brand = $this->brand( $post );
		if ( '' !== $brand ) {
			$node['brand'] = array( '@type' => 'Brand', 'name' => $brand );
		}

		if ( $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_price' ) ) {
			$low  = (float) $product->get_variation_price( 'min', true );
			$high = (float) $product->get_variation_price( 'max', true );
			if ( $low > 0 ) {
				$node['offers'] = array(
					'@type'         => 'AggregateOffer',
					'lowPrice'      => wc_format_decimal( $low, wc_get_price_decimals() ),
					'highPrice'     => wc_format_decimal( $high, wc_get_price_decimals() ),
					'priceCurrency' => get_woocommerce_currency(),
					'offerCount'    => count( $product->get_children() ),
					'availability'  => self::availability( $product ),
					'url'           => $url,
				);
			}
		} elseif ( '' !== (string) $product->get_price() ) {
			$node['offers'] = array(
				'@type'         => 'Offer',
				'price'         => wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() ),
				'priceCurrency' => get_woocommerce_currency(),
				'availability'  => self::availability( $product ),
				'url'           => $url,
				'itemCondition' => 'https://schema.org/NewCondition',
			);
			if ( $product->is_on_sale() && $product->get_date_on_sale_to() ) {
				$node['offers']['priceValidUntil'] = $product->get_date_on_sale_to()->date( 'Y-m-d' );
			}
		}

		if ( $product->get_review_count() > 0 && (float) $product->get_average_rating() > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (float) $product->get_average_rating(),
				'reviewCount' => (int) $product->get_review_count(),
			);
		}
		return array( $node );
	}

	/** Brand from a brand taxonomy if the store has one (WooCommerce 9.6+ or common brand plugins). */
	private function brand( \WP_Post $post ): string {
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'brand' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$terms = get_the_terms( $post, $tax );
				if ( $terms && ! is_wp_error( $terms ) ) {
					return (string) reset( $terms )->name;
				}
			}
		}
		return '';
	}
}
