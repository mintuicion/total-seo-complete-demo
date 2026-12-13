<?php
namespace TotalSEO\Modules\WooPlus;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Customer type and tax ID in the billing address: checkout, My account, order, profile, e-mails and invoice. */
final class TaxIdFields {

	const TYPE = 'billing_tseo_type';
	const ID   = 'billing_tseo_taxid';

	public function register(): void {
		add_filter( 'woocommerce_billing_fields', array( $this, 'billing' ), 20 );
		add_filter( 'woocommerce_process_checkout_field_' . self::ID, array( TaxId::class, 'clean' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout' ), 10, 2 );
		add_action( 'woocommerce_after_save_address_validation', array( $this, 'validate_address' ), 10, 3 );
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'admin_fields' ) );
		add_filter( 'woocommerce_customer_meta_fields', array( $this, 'profile_fields' ) );
		add_filter( 'woocommerce_email_customer_details_fields', array( $this, 'email_fields' ), 10, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'order_view' ) );
		add_action( 'woocommerce_init', array( $this, 'block_fields' ) );
		add_action( 'woocommerce_validate_additional_field', array( $this, 'validate_block' ), 10, 3 );
	}

	public static function types(): array {
		return array(
			'individual' => __( 'Individual', 'total-seo' ),
			'freelancer' => __( 'Self-employed', 'total-seo' ),
			'company'    => __( 'Company', 'total-seo' ),
		);
	}

	public static function label( string $type ): string {
		return 'company' === $type ? __( 'CIF', 'total-seo' ) : __( 'DNI / NIE', 'total-seo' );
	}

	/** @return array{0:string,1:string} type and tax ID of an order, from the classic or the block checkout. */
	public static function of( \WC_Order $o ): array {
		$id   = (string) $o->get_meta( '_' . self::ID );
		$type = (string) $o->get_meta( '_' . self::TYPE );
		if ( '' === $id ) {
			$id   = (string) $o->get_meta( '_wc_other/total-seo/taxid' );
			$type = (string) $o->get_meta( '_wc_other/total-seo/type' );
		}
		return array( isset( self::types()[ $type ] ) ? $type : 'individual', $id );
	}

	private static function required(): bool {
		return 'required' === Settings::get( 'wp_taxid' );
	}

	public function billing( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		$fields[ self::TYPE ] = array(
			'type'     => 'select',
			'label'    => __( 'Customer type', 'total-seo' ),
			'required' => false,
			'class'    => array( 'form-row-wide' ),
			'options'  => self::types(),
			'default'  => 'individual',
			'priority' => 31,
		);
		$fields[ self::ID ]   = array(
			'type'         => 'text',
			'label'        => __( 'Tax ID (DNI / NIE / CIF)', 'total-seo' ),
			'required'     => self::required(),
			'class'        => array( 'form-row-wide' ),
			'autocomplete' => 'off',
			'priority'     => 32,
		);
		return $fields;
	}

	private static function error_for( string $country, string $type, string $id ): string {
		if ( '' === $id || 'ES' !== $country || ! Settings::get( 'wp_taxid_validate' ) || TaxId::valid( $id, $type ) ) {
			return '';
		}
		return 'company' === $type
			? __( 'The CIF is not valid. Check the letter, the digits and the control character.', 'total-seo' )
			: __( 'The DNI or NIE is not valid. Check the digits and the letter.', 'total-seo' );
	}

	public function validate_checkout( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof \WP_Error ) {
			return;
		}
		$msg = self::error_for( (string) ( $data['billing_country'] ?? '' ), (string) ( $data[ self::TYPE ] ?? '' ), (string) ( $data[ self::ID ] ?? '' ) );
		if ( '' !== $msg ) {
			$errors->add( 'tseo_taxid', $msg );
		}
	}

	public function validate_address( $user_id, $group, $address ): void {
		if ( 'billing' !== $group || ! is_array( $address ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce verified the nonce before this action.
		$msg = self::error_for( (string) ( $address['billing_country']['value'] ?? ( $_POST['billing_country'] ?? '' ) ), (string) ( $_POST[ self::TYPE ] ?? '' ), TaxId::clean( (string) ( $_POST[ self::ID ] ?? '' ) ) ); // phpcs:ignore WordPress.Security
		if ( '' !== $msg ) {
			wc_add_notice( $msg, 'error' );
		}
	}

	public function admin_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		$fields['tseo_type']  = array( 'label' => __( 'Customer type', 'total-seo' ), 'show' => true, 'type' => 'select', 'options' => self::types(), 'wrapper_class' => 'form-field-wide' );
		$fields['tseo_taxid'] = array( 'label' => __( 'Tax ID', 'total-seo' ), 'show' => true, 'wrapper_class' => 'form-field-wide' );
		return $fields;
	}

	public function profile_fields( $groups ) {
		if ( is_array( $groups ) && isset( $groups['billing']['fields'] ) ) {
			$groups['billing']['fields'][ self::TYPE ] = array( 'label' => __( 'Customer type', 'total-seo' ), 'description' => '', 'type' => 'select', 'options' => self::types() );
			$groups['billing']['fields'][ self::ID ]   = array( 'label' => __( 'Tax ID', 'total-seo' ), 'description' => '' );
		}
		return $groups;
	}

	public function email_fields( $fields, $sent_to_admin, $order ) {
		if ( is_array( $fields ) && $order instanceof \WC_Order ) {
			list( $type, $id ) = self::of( $order );
			if ( '' !== $id ) {
				$fields['tseo_taxid'] = array( 'label' => self::label( $type ), 'value' => $id );
			}
		}
		return $fields;
	}

	public function order_view( $order ): void {
		if ( $order instanceof \WC_Order ) {
			list( $type, $id ) = self::of( $order );
			if ( '' !== $id ) {
				echo '<p class="tseo-taxid"><strong>' . esc_html( self::label( $type ) ) . ':</strong> ' . esc_html( $id ) . '</p>';
			}
		}
	}

	/* ------------------------------------------------- WooCommerce checkout block */

	public function block_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$opts = array();
		foreach ( self::types() as $v => $l ) {
			$opts[] = array( 'value' => $v, 'label' => $l );
		}
		woocommerce_register_additional_checkout_field( array( 'id' => 'total-seo/type', 'label' => __( 'Customer type', 'total-seo' ), 'location' => 'contact', 'type' => 'select', 'options' => $opts, 'required' => false ) );
		woocommerce_register_additional_checkout_field( array( 'id' => 'total-seo/taxid', 'label' => __( 'Tax ID (DNI / NIE / CIF)', 'total-seo' ), 'location' => 'contact', 'type' => 'text', 'required' => self::required() ) );
	}

	public function validate_block( $errors, $key, $value ): void {
		if ( 'total-seo/taxid' !== $key || ! $errors instanceof \WP_Error || '' === trim( (string) $value ) || ! Settings::get( 'wp_taxid_validate' ) ) {
			return;
		}
		$v = TaxId::clean( (string) $value );
		// The block checkout validates fields one by one, so the type is not known here: accept either kind of number.
		if ( ! ( TaxId::dni( $v ) || TaxId::nie( $v ) || TaxId::cif( $v ) ) ) {
			$errors->add( 'tseo_taxid', __( 'The tax ID is not valid. Check the digits and the letter.', 'total-seo' ) );
		}
	}
}
