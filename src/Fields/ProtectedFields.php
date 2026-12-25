<?php
/**
 * The core fields that cannot be removed or made optional.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Fields;

/**
 * WooCommerce, payment gateways and tax calculation need these (SPEC §6 item 1).
 */
final class ProtectedFields {

	const DEFAULTS = array( 'country', 'state', 'postcode', 'city', 'address_1', 'email', 'first_name', 'last_name' );

	/**
	 * The protected core field names. A filter can add to the list, never remove from it.
	 *
	 * @return string[]
	 */
	public static function all() {
		$filtered = apply_filters( 'perfcf_protected_fields', self::DEFAULTS );
		$filtered = is_array( $filtered ) ? array_filter( $filtered, 'is_string' ) : array();
		return array_values( array_unique( array_merge( self::DEFAULTS, $filtered ) ) );
	}

	/**
	 * Whether a core field name is protected.
	 *
	 * @param string $name Core field name, such as `postcode`.
	 * @return bool
	 */
	public static function is_protected( $name ) {
		return in_array( $name, self::all(), true );
	}

	/**
	 * The one line the settings screen shows beside a protected field.
	 *
	 * @return string
	 */
	public static function reason() {
		return __( 'WooCommerce, payment gateways or tax calculation need this field.', 'performant-checkout-fields-for-woocommerce' );
	}
}
