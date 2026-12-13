<?php
namespace TotalSEO\Pkg;

use TotalSEO\Addon;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Total SEO Shop: WooCommerce extras: DNI/NIE/CIF, invoices, abandoned carts, wishlist and product feed.
 *
 * Plugs into the Total SEO core through filters (see TotalSEO\Addon).
 */
final class Shop extends Addon {

	public const NAME = 'Total SEO Shop';

	public const MODULES = array(
		'wooplus' => \TotalSEO\Modules\WooPlus\WooPlus::class,
		'woocart' => \TotalSEO\Modules\WooCart\WooCart::class,
		'wishlist' => \TotalSEO\Modules\Wishlist\Wishlist::class,
		'feed' => \TotalSEO\Modules\Feed\Feed::class,
	);
	public const DASHBOARD_ONLY = array();
	public const BACKGROUND     = array();
	public const TAB_KEYS       = array(  );
	public const LIST_KEYS      = array( 'wp_remove' );

	protected function defaults(): array {
		return array(
			'modules' => array(
				'wooplus'   => 0,
				'woocart'   => 0,
				'wishlist'  => 0,
				'feed'      => 0,
			),
			'wp_taxid'            => '',
			'wp_taxid_validate'   => 1,
			// Abandoned carts.
			'ac_guests'           => 1,
			'ac_wait'             => 60,
			'ac_notice'           => '',
			'ac_coupon_days'      => 7,
			'ac_keep_days'        => 60,
			'ac_e1_on'            => 1,
			'ac_e1_delay'         => 1,
			'ac_e1_subject'       => '',
			'ac_e1_body'          => '',
			'ac_e1_coupon'        => 0,
			'ac_e2_on'            => 0,
			'ac_e2_delay'         => 24,
			'ac_e2_subject'       => '',
			'ac_e2_body'          => '',
			'ac_e2_coupon'        => 0,
			'ac_e3_on'            => 0,
			'ac_e3_delay'         => 72,
			'ac_e3_subject'       => '',
			'ac_e3_body'          => '',
			'ac_e3_coupon'        => 10,
			// Wishlist.
			'wl_loop'             => 1,
			'wl_single'           => 1,
			'wl_color'            => '#e11d48',
			'wl_page'             => 0,
			// Product feed.
			'feed_condition'      => 'new',
			'feed_brand'          => '',
			'feed_gtin_meta'      => '',
			'feed_oos'            => 0,
			'feed_google_cat'     => '',
			'wp_remove'           => array(),
			'wp_phone_optional'   => 0,
			'wp_strip_product'    => 0,
			'wp_strip_cat'        => 0,
			'wp_strip_tag'        => 0,
			'wp_strip_brand'      => 0,
			'wp_buynow'           => 0,
			'wp_hide_price'       => 0,
			'wp_hide_text'        => '',
			'wp_inv'              => 0,
			'wp_inv_prefix'       => 'F-',
			'wp_inv_start'        => 1,
			'wp_inv_issuer'       => '',
			'wp_inv_footer'       => '',
			'wp_inv_attach'       => 1,
			// Custom types and fields.
		);
	}

	protected function module_names(): array {
		return array(
			'wooplus'   => __( 'Shop extras: checkout fields, buy now, hide prices, PDF invoices', 'total-seo' ),
			'woocart'   => __( 'Abandoned cart e-mails for WooCommerce', 'total-seo' ),
			'wishlist'  => __( 'Wishlist for WooCommerce', 'total-seo' ),
			'feed'      => __( 'Product feed for Google Merchant Center and Meta catalogue', 'total-seo' ),
		);
	}

	protected function panel_tabs(): array {
		return array(
			'shop' => array( __( 'Shop extras', 'total-seo' ), array( 'wooplus' ) ),
			'cart' => array( __( 'Abandoned carts', 'total-seo' ), array( 'woocart' ) ),
			'wishlist' => array( __( 'Wishlist', 'total-seo' ), array( 'wishlist' ) ),
			'feed' => array( __( 'Product feed', 'total-seo' ), array( 'feed' ) ),
		);
	}

	protected function panel_schema(): array {
		$yes = static fn( string $k, string $l, string $h = '' ): array => array( 'key' => $k, 'type' => 'check', 'label' => $l, 'help' => $h );
		return array(
			'shop'         => array(
				array(
					'title'  => __( 'Checkout and catalogue', 'total-seo' ),
					'desc'   => __( 'Only active when WooCommerce is installed.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'wp_remove', 'type' => 'multi', 'label' => __( 'Remove these checkout fields', 'total-seo' ), 'options' => array( 'billing_company' => __( 'Company', 'total-seo' ), 'billing_address_2' => __( 'Address line 2', 'total-seo' ), 'billing_phone' => __( 'Phone', 'total-seo' ), 'order_comments' => __( 'Order notes', 'total-seo' ) ) ),
						array( 'key' => 'wp_strip_product', 'type' => 'check', 'label' => __( 'Shorter product URLs: remove the base (/product/) from product addresses', 'total-seo' ), 'help' => __( 'Old addresses redirect to the new ones with a 301. A page or post with the same address always wins over a product or category, so give them different names. Bases that contain %product_cat% are not supported. Check the shop after turning this on, and clear the page cache.', 'total-seo' ) ),
						$yes( 'wp_strip_cat', __( 'Shorter category URLs: remove the base (/product-category/)', 'total-seo' ) ),
						$yes( 'wp_strip_tag', __( 'Shorter tag URLs: remove the base (/product-tag/)', 'total-seo' ) ),
						$yes( 'wp_strip_brand', __( 'Shorter brand URLs: remove the base (/brand/)', 'total-seo' ) ),
						$yes( 'wp_phone_optional', __( 'Make the phone optional', 'total-seo' ) ),
						$yes( 'wp_buynow', __( 'Add a "Buy now" button that goes straight to checkout', 'total-seo' ) ),
						$yes( 'wp_hide_price', __( 'Hide prices and the cart button from visitors who are not logged in', 'total-seo' ) ),
						array( 'key' => 'wp_hide_text', 'type' => 'text', 'label' => __( 'Message shown instead (empty = automatic, translated)', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'Customer tax ID (DNI, NIE, CIF)', 'total-seo' ),
					'desc'   => __( 'Adds a customer type (individual, self-employed, company) and a tax ID field to the billing address. It is saved with the order, shown in the order, in the customer profile, in My account, in the e-mails and on the PDF invoice.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'wp_taxid', 'type' => 'select', 'label' => __( 'Tax ID field', 'total-seo' ), 'options' => array( '' => __( 'Off', 'total-seo' ), 'optional' => __( 'Optional', 'total-seo' ), 'required' => __( 'Required', 'total-seo' ) ) ),
						$yes( 'wp_taxid_validate', __( 'Check Spanish DNI, NIE and CIF numbers when the country is Spain', 'total-seo' ), __( 'Checks the format and the control letter. Other countries are not checked.', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'PDF invoices', 'total-seo' ),
					'desc'   => __( 'Creates a numbered PDF invoice for each completed order. Check with your accountant that the layout and numbering meet the rules of your country.', 'total-seo' ),
					'fields' => array(
						$yes( 'wp_inv', __( 'Create PDF invoices', 'total-seo' ) ),
						array( 'key' => 'wp_inv_prefix', 'type' => 'text', 'label' => __( 'Number prefix', 'total-seo' ) ),
						array( 'key' => 'wp_inv_start', 'type' => 'number', 'min' => 1, 'max' => 99999999, 'label' => __( 'Next invoice number', 'total-seo' ), 'help' => __( 'Used only when no invoice has been created yet.', 'total-seo' ) ),
						array( 'key' => 'wp_inv_issuer', 'type' => 'textarea', 'label' => __( 'Your business details', 'total-seo' ), 'help' => __( 'Name, tax ID, address, one per line. They appear at the top of the invoice.', 'total-seo' ) ),
						array( 'key' => 'wp_inv_footer', 'type' => 'text', 'label' => __( 'Footer text', 'total-seo' ) ),
						$yes( 'wp_inv_attach', __( 'Attach the invoice to the "order completed" e-mail', 'total-seo' ) ),
					),
				),
			),
			'cart'         => array(
				array(
					'title'  => __( 'Abandoned carts', 'total-seo' ),
					'desc'   => __( 'Saves the cart of logged-in customers and of visitors who typed their e-mail at checkout, and e-mails them a link to finish the purchase. A completed order cancels the e-mails. Every e-mail has an unsubscribe link. Tell your customers in your privacy policy.', 'total-seo' ),
					'fields' => array(
						$yes( 'ac_guests', __( 'Also save carts of visitors who are not logged in (e-mail typed at checkout)', 'total-seo' ) ),
						array( 'key' => 'ac_notice', 'type' => 'text', 'label' => __( 'Notice under the e-mail field (optional)', 'total-seo' ), 'help' => __( 'For example: We may e-mail you if you leave without paying.', 'total-seo' ) ),
						array( 'key' => 'ac_wait', 'type' => 'number', 'min' => 15, 'max' => 1440, 'label' => __( 'Minutes without activity before a cart counts as abandoned', 'total-seo' ) ),
						array( 'key' => 'ac_coupon_days', 'type' => 'number', 'min' => 1, 'max' => 90, 'label' => __( 'Coupons are valid for (days)', 'total-seo' ) ),
						array( 'key' => 'ac_keep_days', 'type' => 'number', 'min' => 7, 'max' => 365, 'label' => __( 'Delete saved carts after (days)', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'E-mail 1', 'total-seo' ),
					'fields' => array(
						$yes( 'ac_e1_on', __( 'Send this e-mail', 'total-seo' ) ),
						array( 'key' => 'ac_e1_delay', 'type' => 'number', 'min' => 1, 'max' => 720, 'label' => __( 'Hours after the cart is abandoned', 'total-seo' ) ),
						array( 'key' => 'ac_e1_subject', 'type' => 'text', 'label' => __( 'Subject (empty = a ready-made text)', 'total-seo' ) ),
						array( 'key' => 'ac_e1_body', 'type' => 'textarea', 'label' => __( 'Message (empty = a ready-made text)', 'total-seo' ), 'help' => __( 'You can use {name}, {items}, {link}, {coupon} and {shop}. Plain text; line breaks are kept.', 'total-seo' ) ),
						array( 'key' => 'ac_e1_coupon', 'type' => 'number', 'min' => 0, 'max' => 90, 'label' => __( 'Discount coupon in % (0 = none)', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'E-mail 2', 'total-seo' ),
					'fields' => array(
						$yes( 'ac_e2_on', __( 'Send this e-mail', 'total-seo' ) ),
						array( 'key' => 'ac_e2_delay', 'type' => 'number', 'min' => 1, 'max' => 720, 'label' => __( 'Hours after the cart is abandoned', 'total-seo' ) ),
						array( 'key' => 'ac_e2_subject', 'type' => 'text', 'label' => __( 'Subject (empty = a ready-made text)', 'total-seo' ) ),
						array( 'key' => 'ac_e2_body', 'type' => 'textarea', 'label' => __( 'Message (empty = a ready-made text)', 'total-seo' ), 'help' => __( 'You can use {name}, {items}, {link}, {coupon} and {shop}. Plain text; line breaks are kept.', 'total-seo' ) ),
						array( 'key' => 'ac_e2_coupon', 'type' => 'number', 'min' => 0, 'max' => 90, 'label' => __( 'Discount coupon in % (0 = none)', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'E-mail 3', 'total-seo' ),
					'fields' => array(
						$yes( 'ac_e3_on', __( 'Send this e-mail', 'total-seo' ) ),
						array( 'key' => 'ac_e3_delay', 'type' => 'number', 'min' => 1, 'max' => 720, 'label' => __( 'Hours after the cart is abandoned', 'total-seo' ) ),
						array( 'key' => 'ac_e3_subject', 'type' => 'text', 'label' => __( 'Subject (empty = a ready-made text)', 'total-seo' ) ),
						array( 'key' => 'ac_e3_body', 'type' => 'textarea', 'label' => __( 'Message (empty = a ready-made text)', 'total-seo' ), 'help' => __( 'You can use {name}, {items}, {link}, {coupon} and {shop}. Plain text; line breaks are kept.', 'total-seo' ) ),
						array( 'key' => 'ac_e3_coupon', 'type' => 'number', 'min' => 0, 'max' => 90, 'label' => __( 'Discount coupon in % (0 = none)', 'total-seo' ) ),
					),
				),
			),
			'wishlist'     => array(
				array(
					'title'  => __( 'Wishlist', 'total-seo' ),
					'desc'   => __( 'Adds a heart to products. Put [tseo_wishlist] on a page to show the saved products. It works with the page cache: the list is loaded by the browser.', 'total-seo' ),
					'fields' => array(
						$yes( 'wl_loop', __( 'Show the heart on product lists', 'total-seo' ) ),
						$yes( 'wl_single', __( 'Show the heart on the product page', 'total-seo' ) ),
						array( 'key' => 'wl_color', 'type' => 'color', 'label' => __( 'Heart colour', 'total-seo' ) ),
						array( 'key' => 'wl_page', 'type' => 'number', 'min' => 0, 'max' => 99999999, 'label' => __( 'ID of the wishlist page (optional)', 'total-seo' ), 'help' => __( 'Adds a "View wishlist" link on the product page. The ID is in the address when you edit the page.', 'total-seo' ) ),
					),
				),
			),
			'feed'         => array(
				array(
					'title'  => __( 'Product feed', 'total-seo' ),
					'desc'   => __( 'A feed for Google Merchant Center and the Meta catalogue (Facebook and Instagram shops), at /total-seo-feed.xml on your site. It is built once a day and when a product changes, never while a visitor waits.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'feed_condition', 'type' => 'select', 'label' => __( 'Condition', 'total-seo' ), 'options' => array( 'new' => __( 'New', 'total-seo' ), 'refurbished' => __( 'Refurbished', 'total-seo' ), 'used' => __( 'Used', 'total-seo' ) ) ),
						array( 'key' => 'feed_brand', 'type' => 'text', 'label' => __( 'Brand', 'total-seo' ), 'help' => __( 'A taxonomy or attribute name (for example product_brand or pa_marca), or a fixed brand name. Empty uses the site name.', 'total-seo' ) ),
						array( 'key' => 'feed_gtin_meta', 'type' => 'text', 'label' => __( 'Custom field that holds the GTIN / EAN (optional)', 'total-seo' ) ),
						array( 'key' => 'feed_google_cat', 'type' => 'text', 'label' => __( 'Google product category (optional)', 'total-seo' ), 'help' => __( 'Number or full name from the Google list, applied to every product.', 'total-seo' ) ),
						$yes( 'feed_oos', __( 'Include products that are out of stock', 'total-seo' ) ),
					),
				),
			),
		);
	}

	protected function save_tabs(): array {
		return array();
	}

	public function __construct() {
		add_action( 'tseo_panel_before_cart', array( $this, 'cart_summary' ) );
	}

	/** Shows the abandoned-cart figures above the settings. */
	public function cart_summary(): void {
		if ( Settings::module_enabled( 'woocart' ) && '' !== \TotalSEO\Modules\WooCart\WooCart::summary() ) {
			echo '<p><strong>' . esc_html( \TotalSEO\Modules\WooCart\WooCart::summary() ) . '</strong></p>';
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'tseo_ac_cron' );
		wp_clear_scheduled_hook( 'tseo_feed_cron' );
	}
}
