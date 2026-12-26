<?php
/**
 * Reads an order's added-field values, from either checkout, into one list.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Orders;

use Performant\CheckoutFields\Classic\Save;
use Performant\CheckoutFields\Express\Guard;
use Performant\CheckoutFields\Fields\Store;

/**
 * `Orders\Values` (SPEC §9 component 7): the fields named in the order's `_perfcf_labels` row, in that order.
 */
final class Values {

	/**
	 * The order's values as `array( key, label, value )` entries; no output, no query beyond loading the order.
	 *
	 * @param mixed $order A WC_Order, a refund, an order id, or anything else.
	 * @return array<int, array{key: string, label: string, value: string}>
	 */
	public static function for_order( $order ): array {
		$order = self::resolve( $order );
		if ( null === $order ) {
			return array();
		}
		$labels = self::meta( $order, Save::LABELS_META );
		if ( ! is_array( $labels ) ) {
			return array();
		}
		$values = array();
		foreach ( $labels as $key => $label ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			$label = is_string( $label ) && '' !== $label ? $label : self::current_label( $key );
			foreach ( self::stored( $order, $key ) as $entry_key => $value ) {
				$shipping = 0 === strpos( $entry_key, 'shipping_' );
				$values[] = array(
					'key'   => $entry_key,
					'label' => $shipping ? sprintf( /* translators: %s: field label. */ __( '%s (shipping)', 'performant-checkout-fields-for-woocommerce' ), $label ) : $label,
					'value' => $value,
				);
			}
		}
		return $values;
	}

	/**
	 * Labels, by key, of the required fields an express payment left out (`Express\Guard`, F7). Kept apart from
	 * for_order(), so the public values list holds only what the shopper gave.
	 *
	 * @param mixed $order A WC_Order, a refund, an order id, or anything else.
	 * @return array<string, string>
	 */
	public static function not_collected( $order ): array {
		$order = self::resolve( $order );
		$keys  = null === $order ? null : self::meta( $order, Guard::NOT_COLLECTED );
		if ( null === $order || ! is_array( $keys ) ) {
			return array();
		}
		$labels = self::meta( $order, Save::LABELS_META );
		$labels = is_array( $labels ) ? $labels : array();
		$found  = array();
		foreach ( array_filter( $keys, 'is_string' ) as $key ) {
			$found[ $key ] = isset( $labels[ $key ] ) && is_string( $labels[ $key ] ) && '' !== $labels[ $key ] ? $labels[ $key ] : self::current_label( $key );
		}
		return $found;
	}

	/**
	 * The order object for what the caller passed, or null. WooCommerce has no stubs in PHPStan here, so
	 * orders are recognised by class name and called through `object`.
	 *
	 * @param mixed $order Order, refund, id or anything.
	 * @return object|null
	 */
	public static function resolve( $order ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		if ( is_int( $order ) || ( is_string( $order ) && ctype_digit( $order ) ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( is_object( $order ) && is_a( $order, 'WC_Order_Refund' ) && method_exists( $order, 'get_parent_id' ) ) {
			$order = wc_get_order( (int) call_user_func( array( $order, 'get_parent_id' ) ) );
		}
		return is_object( $order ) && is_a( $order, 'WC_Order' ) ? $order : null;
	}

	/**
	 * Stored values for one field: `key => value`, plus `shipping_<key>` when an address field has one.
	 *
	 * @param object $order Order.
	 * @param string $key   Field key.
	 * @return array<string, string>
	 */
	private static function stored( object $order, string $key ): array {
		$field  = self::definition( $key );
		$type   = is_array( $field ) ? ( $field['type'] ?? '' ) : '';
		$found  = array();
		$groups = array(
			$key               => array( '_perfcf_' . $key, 'billing' ),
			'shipping_' . $key => array( '_perfcf_shipping_' . $key, 'shipping' ),
		);
		foreach ( $groups as $entry_key => $source ) {
			$value = self::meta( $order, $source[0] );
			$value = is_scalar( $value ) ? (string) $value : '';
			if ( '' === $value ) {
				$value = self::block_value( $order, $key, $field, $source[1] );
			}
			if ( '' === $value ) {
				continue;
			}
			$found[ $entry_key ] = 'checkbox' === $type && '1' === $value ? __( 'Yes', 'performant-checkout-fields-for-woocommerce' ) : $value;
		}
		return $found;
	}

	/**
	 * A value WooCommerce's block checkout stored; '' when there is none.
	 *
	 * @param object            $order Order.
	 * @param string            $key   Field key.
	 * @param array<mixed>|null $field Current definition, if it still exists.
	 * @param string            $group `billing` or `shipping`.
	 * @return string
	 */
	private static function block_value( object $order, string $key, $field, string $group ): string {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Package' ) || ! class_exists( '\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields' ) ) {
			return '';
		}
		$location = is_array( $field ) ? ( $field['location'] ?? '' ) : '';
		if ( 'address' === $location ) {
			$groups = array( $group );
		} elseif ( '' !== $location ) {
			$groups = 'billing' === $group ? array( 'other' ) : array();
		} else {
			// The field was deleted, so its place is unknown: look wherever it could have been.
			$groups = 'billing' === $group ? array( 'other', 'billing' ) : array( 'shipping' );
		}
		$helper = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class );
		foreach ( $groups as $name ) {
			$value = $helper->get_field_from_object( 'perfcf/' . $key, $order, $name );
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				return (string) $value;
			}
		}
		return '';
	}

	/**
	 * The current definition of a field, or null.
	 *
	 * @param string $key Field key.
	 * @return array<mixed>|null
	 */
	private static function definition( string $key ) {
		foreach ( Store::fields() as $field ) {
			if ( is_array( $field ) && ( $field['key'] ?? null ) === $key ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * The label to use when the order has none: the current field's, then the key.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private static function current_label( string $key ): string {
		$field = self::definition( $key );
		return is_array( $field ) && is_string( $field['label'] ?? null ) && '' !== $field['label'] ? $field['label'] : $key;
	}

	/**
	 * One meta value, read from the order object's loaded meta.
	 *
	 * @param object $order Order.
	 * @param string $key   Meta key.
	 * @return mixed
	 */
	private static function meta( object $order, string $key ) {
		return method_exists( $order, 'get_meta' ) ? $order->get_meta( $key ) : '';
	}
}
