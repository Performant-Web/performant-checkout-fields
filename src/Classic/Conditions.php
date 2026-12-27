<?php
/**
 * Data attributes and the small script that show and hide conditioned fields on the classic checkout.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Classic;

use Performant\CheckoutFields\Fields\Rules;
use Performant\CheckoutFields\Fields\Store;

/**
 * `Classic\Conditions` (SPEC §9 component 18, F12). The server decides for the order (`Classic\Save`); this only
 * shows the shopper what applies. The page holds field keys, tests and option values, nothing else (SPEC §9 States).
 */
final class Conditions {

	/**
	 * Hook the attributes and the script.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'attributes' ), Filter::PRIORITY + 1 );
		add_action( 'woocommerce_before_checkout_form', array( self::class, 'enqueue' ) );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_filter( 'woocommerce_checkout_fields', array( self::class, 'attributes' ), Filter::PRIORITY + 1 );
		remove_action( 'woocommerce_before_checkout_form', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds `data-perfcf-on`, `-test` and `-value` to each conditioned field, and to its shipping copy.
	 *
	 * @param mixed $fields Checkout fields by section.
	 * @return mixed
	 */
	public static function attributes( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		$stored = Store::fields();
		foreach ( $stored as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['key'] ) || ! is_string( $field['key'] ) ) {
				continue;
			}
			$condition = Rules::condition( $field, $stored );
			if ( null === $condition ) {
				continue;
			}
			$data = array(
				'data-perfcf-on'    => 'perfcf_' . $condition['field'],
				'data-perfcf-test'  => $condition['test'],
				'data-perfcf-value' => $condition['value'],
			);
			foreach ( array(
				'billing'  => 'perfcf_' . $field['key'],
				'shipping' => 'perfcf_shipping_' . $field['key'],
				'order'    => 'perfcf_' . $field['key'],
			) as $section => $name ) {
				if ( isset( $fields[ $section ][ $name ] ) && is_array( $fields[ $section ][ $name ] ) ) {
					$existing = isset( $fields[ $section ][ $name ]['custom_attributes'] ) && is_array( $fields[ $section ][ $name ]['custom_attributes'] ) ? $fields[ $section ][ $name ]['custom_attributes'] : array();

					$fields[ $section ][ $name ]['custom_attributes'] = $data + $existing;
				}
			}
		}
		return $fields;
	}

	/**
	 * Loads the script when at least one live condition exists. `woocommerce_before_checkout_form` is fired by the
	 * classic checkout template only, so the block checkout and other pages get nothing.
	 */
	public static function enqueue(): void {
		$stored = Store::fields();
		foreach ( $stored as $field ) {
			if ( is_array( $field ) && null !== Rules::condition( $field, $stored ) ) {
				wp_enqueue_script( 'perfcf-conditions', plugins_url( 'assets/js/conditions.js', PERFCF_FILE ), array(), PERFCF_VERSION, true );
				return;
			}
		}
	}
}
