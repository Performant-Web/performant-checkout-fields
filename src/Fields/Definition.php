<?php
/**
 * The rules for an added field and for the values shoppers send for it.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Fields;

use WP_Error;

/**
 * Validates and sanitises one added-field definition, and one value for it (SPEC §9 component 2, F1, F5).
 * Pure logic: callers pass the stored fields and deleted keys; output is plain text that callers still escape.
 */
final class Definition {

	const TYPES       = array( 'text', 'select', 'checkbox', 'date', 'textarea', 'radio' );
	const TESTS       = array( 'is', 'is_not', 'any', 'empty', 'checked', 'not_checked' );
	const MAX_CART    = 20;
	const LOCATIONS   = array( 'contact', 'address', 'order' );
	const MAX_TEXT    = 100;
	const MAX_KEY     = 40;
	const MAX_VALUE   = 1000;
	const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';

	const WC_NAMES    = array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone', 'email' );
	const WC_OTHERS   = array( 'order_comments', 'account_username', 'account_password', 'createaccount', 'ship_to_different_address', 'terms', 'payment_method', 'shipping_method' );
	const WC_PREFIXES = array( 'billing_', 'shipping_', 'account_', 'order_' );

	/**
	 * The sanitised definition, or why it can't be saved.
	 *
	 * An edit passes `original_key`, the stored key of the field being edited; without it the field is new.
	 *
	 * @param array<mixed> $input        What the settings screen sent.
	 * @param array<mixed> $existing     Stored added fields (Store::fields()).
	 * @param string[]     $deleted_keys Keys of deleted fields (Store::deleted_keys()).
	 * @return array<string, mixed>|WP_Error
	 */
	public static function validate( array $input, array $existing, array $deleted_keys ) {
		$original = isset( $input['original_key'] ) && is_string( $input['original_key'] ) ? $input['original_key'] : '';
		$editing  = '' !== $original && null !== self::find( $existing, $original );

		if ( ! $editing && count( $existing ) >= Store::MAX_FIELDS ) {
			/* translators: %d: the most added fields a store can have. */
			return self::error( sprintf( __( 'You have %d fields, the limit. Delete one to add another.', 'performant-checkout-fields-for-woocommerce' ), Store::MAX_FIELDS ) );
		}

		$type = self::text_input( $input, 'type' );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return self::error( __( 'Choose a field type.', 'performant-checkout-fields-for-woocommerce' ) );
		}
		$location = self::text_input( $input, 'location' );
		if ( ! in_array( $location, self::LOCATIONS, true ) ) {
			return self::error( __( 'Choose where the field goes.', 'performant-checkout-fields-for-woocommerce' ) );
		}
		$label = self::plain( self::text_input( $input, 'label' ) );
		if ( '' === $label ) {
			return self::error( __( 'Add a label.', 'performant-checkout-fields-for-woocommerce' ) );
		}

		$key = self::key( self::text_input( $input, 'key' ), $label, $editing ? $original : '', $existing, $deleted_keys );
		if ( $key instanceof WP_Error ) {
			return $key;
		}

		$has_options = in_array( $type, array( 'select', 'radio' ), true );
		$options     = $has_options ? self::options( $input['options'] ?? array() ) : array();
		if ( $has_options && array() === $options ) {
			return self::error( __( 'Add at least one option', 'performant-checkout-fields-for-woocommerce' ) );
		}

		$rules = self::rules( $input, $key, $existing );
		if ( $rules instanceof WP_Error ) {
			return $rules;
		}

		return array_merge(
			array(
				'key'         => $key,
				'type'        => $type,
				'label'       => $label,
				'location'    => $location,
				'required'    => filter_var( $input['required'] ?? false, FILTER_VALIDATE_BOOLEAN ),
				'placeholder' => in_array( $type, array( 'text', 'date', 'textarea' ), true ) ? self::plain( self::text_input( $input, 'placeholder' ) ) : '',
				'options'     => $options,
			),
			$rules
		);
	}

	/**
	 * The optional `condition` and `cart` keys, or why they can't be saved (F12, F13).
	 *
	 * @param array<mixed> $input    What the settings screen sent.
	 * @param string       $key      Key of the field being saved.
	 * @param array<mixed> $existing Stored added fields.
	 * @return array<string, mixed>|WP_Error Empty when the field is always shown.
	 */
	private static function rules( array $input, $key, array $existing ) {
		if ( 'when' !== self::text_input( $input, 'show' ) ) {
			return array();
		}
		$condition_on = filter_var( $input['condition_on'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$cart_on      = filter_var( $input['cart_on'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( ! $condition_on && ! $cart_on ) {
			return self::error( __( 'Choose a field, or products or categories, or pick Always.', 'performant-checkout-fields-for-woocommerce' ) );
		}
		foreach ( $existing as $other ) {
			if ( is_array( $other ) && isset( $other['condition']['field'] ) && $other['condition']['field'] === $key ) {
				return self::error( __( 'Other fields are shown only when this one has a value, so it must always be shown.', 'performant-checkout-fields-for-woocommerce' ) );
			}
		}

		$rules = array();
		if ( $condition_on ) {
			$condition = self::condition( is_array( $input['condition'] ?? null ) ? $input['condition'] : array(), $key, $existing );
			if ( $condition instanceof WP_Error ) {
				return $condition;
			}
			$rules['condition'] = $condition;
		}
		if ( $cart_on ) {
			$cart = self::cart( is_array( $input['cart'] ?? null ) ? $input['cart'] : array() );
			if ( $cart instanceof WP_Error ) {
				return $cart;
			}
			$rules['cart'] = $cart;
		}
		return $rules;
	}

	/**
	 * A checked condition: the source field, the test and the value to compare with.
	 *
	 * @param array<mixed> $input    The posted `condition` member.
	 * @param string       $key      Key of the field being saved.
	 * @param array<mixed> $existing Stored added fields.
	 * @return array<string, string>|WP_Error
	 */
	private static function condition( array $input, $key, array $existing ) {
		$source_key = self::text_input( $input, 'field' );
		$source     = $source_key === $key ? null : self::find( $existing, $source_key );
		if ( null === $source || isset( $source['condition'] ) || isset( $source['cart'] ) ) {
			return self::error( __( 'Choose a field that is always shown', 'performant-checkout-fields-for-woocommerce' ) );
		}

		$test     = self::text_input( $input, 'test' );
		$checkbox = isset( $source['type'] ) && 'checkbox' === $source['type'];
		$allowed  = $checkbox ? array( 'checked', 'not_checked' ) : array( 'is', 'is_not', 'any', 'empty' );
		if ( ! in_array( $test, $allowed, true ) ) {
			return self::error( __( 'Choose a test for this field.', 'performant-checkout-fields-for-woocommerce' ) );
		}

		$value = '';
		if ( in_array( $test, array( 'is', 'is_not' ), true ) ) {
			$value = self::plain( self::text_input( $input, 'value' ) );
			if ( '' === $value ) {
				return self::error( __( 'Enter the value to compare with.', 'performant-checkout-fields-for-woocommerce' ) );
			}
			$options = isset( $source['options'] ) && is_array( $source['options'] ) ? $source['options'] : array();
			if ( isset( $source['type'] ) && in_array( $source['type'], array( 'select', 'radio' ), true ) && ! in_array( $value, $options, true ) ) {
				$label = isset( $source['label'] ) && is_string( $source['label'] ) ? $source['label'] : $source_key;
				/* translators: 1: field label, 2: its options, comma separated. */
				return self::error( sprintf( __( "Type one of %1\$s's options: %2\$s.", 'performant-checkout-fields-for-woocommerce' ), $label, implode( ', ', $options ) ) );
			}
		}
		return array(
			'field' => $source_key,
			'test'  => $test,
			'value' => $value,
		);
	}

	/**
	 * A checked cart rule: product and category ids, at most 20 together, and the variable products among them.
	 *
	 * @param array<mixed> $input The posted `cart` member.
	 * @return array<mixed>|WP_Error
	 */
	private static function cart( array $input ) {
		$cart  = array(
			'products'   => self::ids( $input['products'] ?? array() ),
			'categories' => self::ids( $input['categories'] ?? array() ),
		);
		$total = count( $cart['products'] ) + count( $cart['categories'] );
		if ( 0 === $total ) {
			return self::error( __( 'Choose at least one product or category.', 'performant-checkout-fields-for-woocommerce' ) );
		}
		if ( $total > self::MAX_CART ) {
			return self::error( sprintf( /* translators: %d: the most products and categories one field can use. */ __( 'You can choose up to %d products and categories. Remove one to add another.', 'performant-checkout-fields-for-woocommerce' ), self::MAX_CART ) );
		}
		return self::with_variable( $cart );
	}

	/**
	 * The cart rule with `variable`, the named products that are variable, or without it when there are none. The
	 * block checkout lists a variation by its own id, so it can't enforce such a rule (SPEC F15); the type is read
	 * here, when the field is saved, so checkout reads no product (SPEC §10).
	 *
	 * @param array<mixed> $cart A cart rule.
	 * @return array<mixed>
	 */
	public static function with_variable( array $cart ) {
		unset( $cart['variable'] );
		$variable = array();
		foreach ( isset( $cart['products'] ) && is_array( $cart['products'] ) ? $cart['products'] : array() as $id ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $id ) : null;
			if ( is_object( $product ) && method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) ) {
				$variable[] = (int) $id;
			}
		}
		if ( array() !== $variable ) {
			$cart['variable'] = $variable;
		}
		return $cart;
	}

	/**
	 * Positive integer ids from posted values: junk and duplicates dropped, order kept.
	 *
	 * @param mixed $raw Posted ids.
	 * @return int[]
	 */
	private static function ids( $raw ) {
		$ids = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id ) {
			$id = is_scalar( $id ) ? (string) $id : '';
			if ( ctype_digit( $id ) && (int) $id > 0 && ! in_array( (int) $id, $ids, true ) ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/**
	 * The value to store for a field, or the message to show the shopper.
	 *
	 * @param array<mixed> $field A definition as validate() returns it.
	 * @param mixed        $value What the shopper sent.
	 * @return string|WP_Error
	 */
	public static function validate_value( array $field, $value ) {
		$type  = isset( $field['type'] ) && is_string( $field['type'] ) ? $field['type'] : 'text';
		$label = isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : '';
		$value = is_scalar( $value ) ? wp_unslash( (string) $value ) : '';

		if ( 'checkbox' === $type ) {
			$value = in_array( strtolower( $value ), array( '1', 'on' ), true ) ? '1' : '';
		} elseif ( 'text' === $type ) {
			$value = sanitize_text_field( $value );
		} elseif ( 'textarea' === $type ) {
			$value = sanitize_textarea_field( $value );
		}

		if ( '' === $value ) {
			if ( ! empty( $field['required'] ) ) {
				/* translators: %s: field label. */
				return self::error( sprintf( __( '%s is a required field.', 'performant-checkout-fields-for-woocommerce' ), $label ) );
			}
			return '';
		}

		return self::check_value( $type, $label, $value, $field['options'] ?? array() );
	}

	/**
	 * Type-specific checks on a non-empty value.
	 *
	 * @param string $type    Field type.
	 * @param string $label   Field label, for the message.
	 * @param string $value   Unslashed value.
	 * @param mixed  $options The field's options (select).
	 * @return string|WP_Error
	 */
	private static function check_value( $type, $label, $value, $options ) {
		if ( in_array( $type, array( 'text', 'textarea' ), true ) && mb_strlen( $value ) > self::MAX_VALUE ) {
			/* translators: %s: field label. */
			return self::error( sprintf( __( '%s is too long. Use 1,000 characters or fewer.', 'performant-checkout-fields-for-woocommerce' ), $label ) );
		}
		if ( in_array( $type, array( 'select', 'radio' ), true ) && ! in_array( $value, is_array( $options ) ? $options : array(), true ) ) {
			/* translators: %s: field label. */
			return self::error( sprintf( __( '%s: choose one of the options.', 'performant-checkout-fields-for-woocommerce' ), $label ) );
		}
		if ( 'date' === $type && ! self::is_date( $value ) ) {
			/* translators: %s: field label. */
			return self::error( sprintf( __( '%s: enter a date as YYYY-MM-DD.', 'performant-checkout-fields-for-woocommerce' ), $label ) );
		}
		return $value;
	}

	/**
	 * The key to store: the one given, or one made from the label; checked against every rule.
	 *
	 * @param string       $given    Key the owner typed, or ''.
	 * @param string       $label    Sanitised label.
	 * @param string       $original Stored key of the field being edited, or '' for a new field.
	 * @param array<mixed> $existing Stored added fields.
	 * @param string[]     $deleted  Deleted keys.
	 * @return string|WP_Error
	 */
	private static function key( $given, $label, $original, array $existing, array $deleted ) {
		$given = trim( $given );
		if ( '' !== $original ) {
			return '' === $given || $given === $original ? $original : self::error( __( "A field's key can't be changed.", 'performant-checkout-fields-for-woocommerce' ) );
		}
		$key = '' !== $given ? $given : self::key_from_label( $label, $existing, $deleted );

		if ( ! preg_match( self::KEY_PATTERN, $key ) ) {
			return self::error( __( 'Use lower-case letters, numbers and underscores for the key, starting with a letter.', 'performant-checkout-fields-for-woocommerce' ) );
		}
		$other = self::find( $existing, $key );
		if ( null !== $other ) {
			$other_label = isset( $other['label'] ) && is_string( $other['label'] ) ? $other['label'] : $key;
			/* translators: 1: field key, 2: label of the field that has it. */
			return self::error( sprintf( __( 'The key %1$s is already used by the field %2$s.', 'performant-checkout-fields-for-woocommerce' ), $key, $other_label ) );
		}
		if ( in_array( $key, $deleted, true ) ) {
			/* translators: %s: field key. */
			return self::error( sprintf( __( "The key %s belonged to a deleted field and can't be reused.", 'performant-checkout-fields-for-woocommerce' ), $key ) );
		}
		if ( self::is_woocommerce_key( $key ) ) {
			/* translators: %s: field key. */
			return self::error( sprintf( __( 'WooCommerce uses the key %s.', 'performant-checkout-fields-for-woocommerce' ), $key ) );
		}
		if ( in_array( $key, self::other_plugin_keys(), true ) ) {
			/* translators: %s: field key. */
			return self::error( sprintf( __( 'Another plugin uses the key %s.', 'performant-checkout-fields-for-woocommerce' ), $key ) );
		}
		return $key;
	}

	/**
	 * A key from the label; `field_<n>` when the label has no a-z or 0-9 (Arabic, Japanese…).
	 *
	 * @param string       $label    Sanitised label.
	 * @param array<mixed> $existing Stored added fields.
	 * @param string[]     $deleted  Deleted keys.
	 * @return string
	 */
	private static function key_from_label( $label, array $existing, array $deleted ) {
		$key = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $label ) ), '_' );
		$key = trim( substr( $key, 0, self::MAX_KEY ), '_' );
		if ( '' !== $key ) {
			return $key;
		}
		$n = 1;
		while ( null !== self::find( $existing, 'field_' . $n ) || in_array( 'field_' . $n, $deleted, true ) ) {
			++$n;
		}
		return 'field_' . $n;
	}

	/**
	 * Whether WooCommerce's classic checkout uses, or reserves, the key.
	 *
	 * @param string $key Field key.
	 * @return bool
	 */
	private static function is_woocommerce_key( $key ) {
		if ( in_array( $key, self::WC_NAMES, true ) || in_array( $key, self::WC_OTHERS, true ) ) {
			return true;
		}
		foreach ( self::WC_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Classic checkout field names other plugins added, without our own `perfcf_` ones.
	 *
	 * @return string[]
	 */
	private static function other_plugin_keys() {
		if ( ! function_exists( 'WC' ) || ! did_action( 'woocommerce_init' ) ) {
			return array();
		}
		$keys = array();
		foreach ( WC()->checkout()->get_checkout_fields() as $section ) {
			if ( is_array( $section ) ) {
				$keys = array_merge( $keys, array_map( 'strval', array_keys( $section ) ) );
			}
		}
		return array_values(
			array_filter(
				$keys,
				static function ( $key ) {
					return 0 !== strpos( $key, 'perfcf_' );
				}
			)
		);
	}

	/**
	 * Select options from an array or newline-separated text: cleaned, blanks and duplicates dropped, order kept.
	 *
	 * @param mixed $raw Options as sent.
	 * @return string[]
	 */
	private static function options( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\r\n|\r|\n/', $raw );
		}
		$options = array();
		foreach ( is_array( $raw ) ? $raw : array() as $option ) {
			$option = is_scalar( $option ) ? self::plain( (string) $option ) : '';
			if ( '' !== $option && ! in_array( $option, $options, true ) ) {
				$options[] = $option;
			}
		}
		return $options;
	}

	/**
	 * Whether the value is a real calendar date written as Y-m-d.
	 *
	 * @param string $value Unslashed value.
	 * @return bool
	 */
	private static function is_date( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
			return false;
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * The stored field with this key, or null.
	 *
	 * @param array<mixed> $existing Stored added fields.
	 * @param string       $key      Field key.
	 * @return array<mixed>|null
	 */
	private static function find( array $existing, $key ) {
		foreach ( $existing as $field ) {
			if ( is_array( $field ) && isset( $field['key'] ) && $field['key'] === $key ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * Plain text: tags stripped, sanitised, at most 100 characters.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( mb_substr( sanitize_text_field( wp_strip_all_tags( $text ) ), 0, self::MAX_TEXT ) );
	}

	/**
	 * A string member of the input, or ''.
	 *
	 * @param array<mixed> $input Input.
	 * @param string       $name  Member name.
	 * @return string
	 */
	private static function text_input( array $input, $name ) {
		return isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? (string) $input[ $name ] : '';
	}

	/**
	 * An error whose message names the problem and the fix.
	 *
	 * @param string $message Translated message.
	 * @return WP_Error
	 */
	private static function error( $message ) {
		return new WP_Error( 'perfcf_invalid_field', $message );
	}
}
