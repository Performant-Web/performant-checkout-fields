<?php
/**
 * Decides whether an added field applies.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Fields;

/**
 * The one place a field's condition and cart rule are decided (SPEC §9 component 17). Reads only its
 * arguments: no query, no WooCommerce call, no hook except the filter at the end of applies().
 */
final class Rules {

	/**
	 * Whether the field applies, given the posted values and the cart's ids.
	 *
	 * @param array<mixed>        $field  The added field's definition.
	 * @param array<string,mixed> $values Posted values keyed by added-field key.
	 * @param array<mixed>        $cart   `products` and `categories`, int[] each.
	 * @param array<mixed>        $fields The stored added fields.
	 * @return bool
	 */
	public static function applies( array $field, array $values, array $cart, array $fields ) {
		if ( ! self::condition_holds( $field, $values, $fields ) || ! self::cart_holds( $field, $cart ) ) {
			// The filter can only hide a field (SPEC §9), so a field already hidden never reaches it.
			return false;
		}

		return (bool) apply_filters( 'perfcf_field_applies', true, $field, $values );
	}

	/**
	 * The normalised condition, or null when the field has none or its source field is gone.
	 *
	 * @param array<mixed> $field  The added field's definition.
	 * @param array<mixed> $fields The stored added fields.
	 * @return array<string,string>|null
	 */
	public static function condition( array $field, array $fields ) {
		$condition = isset( $field['condition'] ) && is_array( $field['condition'] ) ? $field['condition'] : array();
		$source    = isset( $condition['field'] ) && is_string( $condition['field'] ) ? $condition['field'] : '';
		if ( '' === $source || ! isset( $condition['test'] ) || ! is_string( $condition['test'] ) ) {
			return null;
		}
		foreach ( $fields as $candidate ) {
			if ( is_array( $candidate ) && isset( $candidate['key'] ) && $candidate['key'] === $source ) {
				return array(
					'field' => $source,
					'test'  => $condition['test'],
					'value' => isset( $condition['value'] ) && is_scalar( $condition['value'] ) ? (string) $condition['value'] : '',
				);
			}
		}
		return null;
	}

	/**
	 * Whether the field has a cart rule with at least one id.
	 *
	 * @param array<mixed> $field The added field's definition.
	 * @return bool
	 */
	public static function has_cart_rule( array $field ) {
		return array() !== self::ids( $field, 'products' ) || array() !== self::ids( $field, 'categories' );
	}

	/**
	 * Whether any field has a cart rule, so the caller reads the cart only then (SPEC §10).
	 *
	 * @param array<mixed> $fields The stored added fields.
	 * @return bool
	 */
	public static function any_cart_rule( array $fields ) {
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && self::has_cart_rule( $field ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether any field has a category rule, so the caller reads category ids only then.
	 *
	 * @param array<mixed> $fields The stored added fields.
	 * @return bool
	 */
	public static function needs_categories( array $fields ) {
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && array() !== self::ids( $field, 'categories' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the field's condition holds; true when it has none.
	 *
	 * @param array<mixed>        $field  The field.
	 * @param array<string,mixed> $values Posted values.
	 * @param array<mixed>        $fields The stored fields.
	 * @return bool
	 */
	private static function condition_holds( array $field, array $values, array $fields ) {
		$condition = self::condition( $field, $fields );
		if ( null === $condition ) {
			return true;
		}
		$raw   = $values[ $condition['field'] ] ?? '';
		$value = trim( is_scalar( $raw ) ? (string) $raw : '' );

		switch ( $condition['test'] ) {
			case 'is':
				return $value === $condition['value'];
			case 'is_not':
				return $value !== $condition['value'];
			case 'any':
				return '' !== $value;
			case 'empty':
				return '' === $value;
			case 'checked':
				return '1' === $value;
			case 'not_checked':
				return '1' !== $value;
		}
		return true;
	}

	/**
	 * Whether the cart matches the field's cart rule; true when it has none.
	 *
	 * @param array<mixed> $field The field.
	 * @param array<mixed> $cart  The cart's ids.
	 * @return bool
	 */
	private static function cart_holds( array $field, array $cart ) {
		$products   = self::ids( $field, 'products' );
		$categories = self::ids( $field, 'categories' );
		if ( array() === $products && array() === $categories ) {
			return true;
		}
		$in_cart_products   = isset( $cart['products'] ) && is_array( $cart['products'] ) ? array_map( 'intval', $cart['products'] ) : array();
		$in_cart_categories = isset( $cart['categories'] ) && is_array( $cart['categories'] ) ? array_map( 'intval', $cart['categories'] ) : array();

		return array() !== array_intersect( $products, $in_cart_products )
			|| array() !== array_intersect( $categories, $in_cart_categories );
	}

	/**
	 * The rule's ids of one kind.
	 *
	 * @param array<mixed> $field The field.
	 * @param string       $kind  `products` or `categories`.
	 * @return int[]
	 */
	private static function ids( array $field, $kind ) {
		if ( ! isset( $field['cart'][ $kind ] ) || ! is_array( $field['cart'][ $kind ] ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'intval', $field['cart'][ $kind ] ) ) );
	}
}
