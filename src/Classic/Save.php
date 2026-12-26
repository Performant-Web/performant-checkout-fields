<?php
/**
 * Validates and stores the added fields' values when an order is placed on the classic checkout.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Classic;

use Performant\CheckoutFields\Fields\Definition;
use Performant\CheckoutFields\Fields\Store;
use WP_Error;

/**
 * `Classic\Save` (SPEC §9 component 5, F5): checks each posted value on the server and writes it to the order
 * through the order object (HPOS-safe), so it goes out with the order's own save.
 */
final class Save {

	const LABELS_META = '_perfcf_labels';

	/**
	 * Hook the checkout actions.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'save' ), 10, 2 );
	}

	/**
	 * Unhook the checkout actions (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10 );
		remove_action( 'woocommerce_checkout_create_order', array( self::class, 'save' ), 10 );
	}

	/**
	 * Adds an error for each value the shopper must correct; WooCommerce then keeps them on the page.
	 *
	 * @param mixed $data   The posted checkout data.
	 * @param mixed $errors WooCommerce's errors for this checkout.
	 */
	public static function validate( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof WP_Error ) {
			return;
		}
		foreach ( self::posted( $data ) as $item ) {
			// WooCommerce already says "<label> is a required field." for an empty required field: once is enough.
			if ( '' === self::raw( $data[ $item['name'] ] ?? '' ) ) {
				continue;
			}
			$result = Definition::validate_value( $item['field'], $data[ $item['name'] ] );
			if ( $result instanceof WP_Error ) {
				$errors->add( 'validation', $result->get_error_message(), array( 'id' => $item['name'] ) );
			}
		}
	}

	/**
	 * Puts each valid, non-empty value and the labels as placed on the order, before WooCommerce saves it.
	 *
	 * @param mixed $order The order being created.
	 * @param mixed $data  The posted checkout data.
	 */
	public static function save( $order, $data ): void {
		// WooCommerce passes a WC_Order; checked by its method, as PHPStan here has no WooCommerce stubs.
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) || ! is_array( $data ) ) {
			return;
		}
		$labels = array();
		foreach ( self::posted( $data ) as $item ) {
			$value = Definition::validate_value( $item['field'], $data[ $item['name'] ] ?? '' );
			if ( $value instanceof WP_Error || '' === $value ) {
				continue;
			}
			$order->update_meta_data( '_' . $item['name'], $value );
			$labels[ $item['field']['key'] ] = isset( $item['field']['label'] ) && is_string( $item['field']['label'] ) ? $item['field']['label'] : '';
		}
		if ( array() !== $labels ) {
			$order->update_meta_data( self::LABELS_META, $labels );
		}
	}

	/**
	 * The added fields this checkout used, with their classic names (`perfcf_<key>`, `perfcf_shipping_<key>`).
	 *
	 * @param array<mixed> $data The posted checkout data.
	 * @return array<int, array{name: string, field: array<mixed>}>
	 */
	private static function posted( array $data ) {
		$items = array();
		foreach ( Store::fields() as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['key'], $field['location'] ) || ! is_string( $field['key'] ) ) {
				continue;
			}
			if ( ! in_array( $field['location'], Definition::LOCATIONS, true ) ) {
				continue;
			}
			$items[]  = array(
				'name'  => 'perfcf_' . $field['key'],
				'field' => $field,
			);
			$shipping = 'perfcf_shipping_' . $field['key'];
			if ( 'address' === $field['location'] && self::uses_shipping( $data, $shipping ) ) {
				$items[] = array(
					'name'  => $shipping,
					'field' => $field,
				);
			}
		}
		return $items;
	}

	/**
	 * Whether WooCommerce used the shipping section for this order. It posts the shipping fields only when the
	 * shopper ships to a different address and the cart needs shipping; otherwise it leaves them out, or fills
	 * them from billing names that ours don't match.
	 *
	 * @param array<mixed> $data The posted checkout data.
	 * @param string       $name Classic name of the shipping field.
	 * @return bool
	 */
	private static function uses_shipping( array $data, $name ) {
		return ! empty( $data['ship_to_different_address'] ) && array_key_exists( $name, $data );
	}

	/**
	 * A posted value as a string, for the empty check.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	private static function raw( $value ) {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
