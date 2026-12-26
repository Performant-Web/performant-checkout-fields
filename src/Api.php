<?php
/**
 * The public developer API (SPEC "For developers").
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields;

use Performant\CheckoutFields\Orders\Values;

/**
 * Holds the filter calls so the global functions stay one line each.
 */
final class Api {

	/**
	 * An order's added-field values, passed through `perfcf_order_values`.
	 *
	 * @param mixed $order A WC_Order, an order id, or anything else (gives an empty list).
	 * @return array<int, array{key: string, label: string, value: string}>
	 */
	public static function order_values( $order ): array {
		if ( ! Lifecycle::woocommerce_ready() ) {
			return array();
		}
		$values = Values::for_order( $order );
		$result = apply_filters( 'perfcf_order_values', $values, Values::resolve( $order ) );
		return is_array( $result ) ? $result : array();
	}
}
