<?php
/**
 * The core fields the Core fields tab lists.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Admin;

/**
 * Names, labels and input cleaning for the Core fields tab.
 */
final class CoreFields {

	const LINK = 'https://github.com/woocommerce/woocommerce/blob/trunk/docs/block-development/extensible-blocks/cart-and-checkout-blocks/removing-checkout-fields.md';

	/**
	 * Core fields the block checkout lets a plugin change.
	 */
	const BLOCK_CHANGEABLE = array( 'company', 'address_2', 'phone' );

	/**
	 * Core field names with WooCommerce's labels, in its default checkout order.
	 *
	 * @return array<string, string>
	 */
	public static function names(): array {
		return array(
			'first_name'     => __( 'First name', 'performant-checkout-fields-for-woocommerce' ),
			'last_name'      => __( 'Last name', 'performant-checkout-fields-for-woocommerce' ),
			'company'        => __( 'Company', 'performant-checkout-fields-for-woocommerce' ),
			'country'        => __( 'Country', 'performant-checkout-fields-for-woocommerce' ),
			'address_1'      => __( 'Address line 1', 'performant-checkout-fields-for-woocommerce' ),
			'address_2'      => __( 'Address line 2', 'performant-checkout-fields-for-woocommerce' ),
			'city'           => __( 'Town / City', 'performant-checkout-fields-for-woocommerce' ),
			'state'          => __( 'State / County', 'performant-checkout-fields-for-woocommerce' ),
			'postcode'       => __( 'Postcode / ZIP', 'performant-checkout-fields-for-woocommerce' ),
			'phone'          => __( 'Phone', 'performant-checkout-fields-for-woocommerce' ),
			'email'          => __( 'Email address', 'performant-checkout-fields-for-woocommerce' ),
			'order_comments' => __( 'Order notes', 'performant-checkout-fields-for-woocommerce' ),
		);
	}

	/**
	 * A cleaned label or placeholder: plain text, 100 characters.
	 *
	 * @param array<mixed> $row  One submitted row.
	 * @param string       $part `label` or `placeholder`.
	 * @return string
	 */
	public static function text( array $row, string $part ): string {
		$value = isset( $row[ $part ] ) && is_string( $row[ $part ] ) ? sanitize_text_field( $row[ $part ] ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 100 ) : substr( $value, 0, 100 );
	}
}
