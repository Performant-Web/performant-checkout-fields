<?php
/**
 * Places the added fields in the classic checkout's sections.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Classic;

use Performant\CheckoutFields\Fields\Rules;

/**
 * Part of `Classic\Filter` (SPEC §9 component 4): turns stored definitions into `woocommerce_form_field()` arguments
 * and puts them where shoppers see them (F1): `order` after the order notes, `contact` right after the billing email,
 * `address` at the end of the billing and the shipping sections.
 */
final class AddedFields {

	const TYPES = array( 'text', 'select', 'checkbox', 'date', 'textarea', 'radio' );

	/**
	 * The sections with the added fields in them, in creation order within each location.
	 *
	 * @param array<mixed> $fields Checkout fields by section.
	 * @param array<mixed> $added  Stored added-field definitions.
	 * @return array<mixed>
	 */
	public static function add( array $fields, array $added ) {
		$contact = 0;
		foreach ( $added as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['key'], $field['location'] ) || ! is_string( $field['key'] ) ) {
				continue;
			}
			$args = self::args( $field );
			switch ( $field['location'] ) {
				case 'order':
					$fields = self::append( $fields, 'order', 'perfcf_' . $field['key'], $args );
					break;
				case 'contact':
					$fields = self::after_email( $fields, 'perfcf_' . $field['key'], $args, ++$contact );
					break;
				case 'address':
					$fields = self::append( $fields, 'billing', 'perfcf_' . $field['key'], $args );
					if ( isset( $fields['shipping'] ) ) {
						$fields = self::append( $fields, 'shipping', 'perfcf_shipping_' . $field['key'], $args );
					}
					break;
			}
		}
		return $fields;
	}

	/**
	 * The definitions without those whose cart rule the cart doesn't match. A condition is left to the page's
	 * script and to `Classic\Save`: the posted values aren't known when the list is built (F12, F13).
	 *
	 * @param array<mixed> $added Stored added-field definitions.
	 * @param array<mixed> $cart  The cart's ids (`Filter::cart()`).
	 * @return array<mixed>
	 */
	public static function matching_cart( array $added, array $cart ) {
		$kept = array();
		foreach ( $added as $field ) {
			if ( is_array( $field ) && Rules::has_cart_rule( $field ) ) {
				$rule_only = $field;
				unset( $rule_only['condition'] );
				if ( ! Rules::applies( $rule_only, array(), $cart, $added ) ) {
					continue;
				}
			}
			$kept[] = $field;
		}
		return $kept;
	}

	/**
	 * The `woocommerce_form_field()` arguments for one definition. A select starts with an empty option, so nothing is
	 * preselected. A radio has no empty option (it would show a blank button) and no placeholder. Options are keyed
	 * by their text.
	 *
	 * @param array<mixed> $field Stored definition.
	 * @return array<string, mixed>
	 */
	public static function args( array $field ) {
		$type        = isset( $field['type'] ) && in_array( $field['type'], self::TYPES, true ) ? $field['type'] : 'text';
		$placeholder = isset( $field['placeholder'] ) && is_string( $field['placeholder'] ) ? $field['placeholder'] : '';
		$args        = array(
			'type'     => $type,
			'label'    => isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : '',
			'required' => ! empty( $field['required'] ),
			'class'    => array( 'form-row-wide' ),
		);
		if ( ! in_array( $type, array( 'checkbox', 'radio' ), true ) ) {
			$args['placeholder'] = $placeholder;
		}
		if ( 'select' === $type ) {
			$empty           = '' !== $placeholder ? $placeholder : __( 'Choose an option', 'performant-checkout-fields-for-woocommerce' );
			$args['options'] = array( '' => $empty ) + self::option_list( $field );
		} elseif ( 'radio' === $type ) {
			$args['options'] = self::option_list( $field );
		}
		return $args;
	}

	/**
	 * The stored options as `text => text`, without empty ones.
	 *
	 * @param array<mixed> $field Stored definition.
	 * @return array<string, string>
	 */
	private static function option_list( array $field ) {
		$list = array();
		foreach ( isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array() as $option ) {
			if ( is_scalar( $option ) && '' !== (string) $option ) {
				$list[ (string) $option ] = (string) $option;
			}
		}
		return $list;
	}

	/**
	 * Adds a field at the end of a section, after the highest priority there.
	 *
	 * @param array<mixed>         $fields  Checkout fields by section.
	 * @param string               $section Section name.
	 * @param string               $key     Field key.
	 * @param array<string, mixed> $args    Field arguments.
	 * @return array<mixed>
	 */
	private static function append( array $fields, $section, $key, array $args ) {
		$current          = isset( $fields[ $section ] ) && is_array( $fields[ $section ] ) ? $fields[ $section ] : array();
		$args['priority'] = self::highest_priority( $current ) + 10;
		$current[ $key ]  = $args;

		$fields[ $section ] = $current;
		return $fields;
	}

	/**
	 * Adds a field right after `billing_email`: next in the array and one more in priority per contact field.
	 * Without the email field it goes at the end of the billing section.
	 *
	 * @param array<mixed>         $fields Checkout fields by section.
	 * @param string               $key    Field key.
	 * @param array<string, mixed> $args   Field arguments.
	 * @param int                  $nth    Which contact field this is, from 1.
	 * @return array<mixed>
	 */
	private static function after_email( array $fields, $key, array $args, $nth ) {
		$billing = isset( $fields['billing'] ) && is_array( $fields['billing'] ) ? $fields['billing'] : array();
		if ( ! isset( $billing['billing_email'] ) || ! is_array( $billing['billing_email'] ) ) {
			return self::append( $fields, 'billing', $key, $args );
		}
		$args['priority'] = (int) ( $billing['billing_email']['priority'] ?? 0 ) + $nth;

		$position = array_search( 'billing_email', array_keys( $billing ), true ) + $nth;

		$fields['billing'] = array_slice( $billing, 0, $position, true ) + array( $key => $args ) + array_slice( $billing, $position, null, true );
		return $fields;
	}

	/**
	 * The highest priority in a section; 0 when none is set.
	 *
	 * @param array<mixed> $section Fields of one section.
	 * @return int
	 */
	private static function highest_priority( array $section ) {
		$highest = 0;
		foreach ( $section as $field ) {
			if ( is_array( $field ) && isset( $field['priority'] ) && is_numeric( $field['priority'] ) ) {
				$highest = max( $highest, (int) $field['priority'] );
			}
		}
		return $highest;
	}
}
