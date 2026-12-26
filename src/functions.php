<?php
/**
 * Global functions for developers.
 *
 * @package Performant\CheckoutFields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perfcf_get_order_values' ) ) {
	/**
	 * An order's added-field values from either checkout: a list of `array( 'key', 'label', 'value' )`.
	 *
	 * @param object|int|null $order Order or order id.
	 * @return array<int, array{key: string, label: string, value: string}>
	 */
	function perfcf_get_order_values( $order ) {
		return Performant\CheckoutFields\Api::order_values( $order );
	}
}
