<?php
/**
 * Registers the added fields with the block checkout and applies the core-field settings to it.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Blocks;

use Performant\CheckoutFields\Classic\Filter;
use Performant\CheckoutFields\Classic\Save;
use Performant\CheckoutFields\Fields\Definition;
use Performant\CheckoutFields\Fields\Rules;
use Performant\CheckoutFields\Fields\Store;
use WP_Error;

/**
 * `Blocks\Register` (SPEC §9 component 6, F3, F6): WooCommerce draws the fields (0 bytes of ours). Values are saved
 * by WooCommerce; we add only the label as placed. The three core options are filtered, never written (SPEC §14).
 */
final class Register {

	const OPTIONS = array(
		'company'   => 'woocommerce_checkout_company_field',
		'address_2' => 'woocommerce_checkout_address_2_field',
		'phone'     => 'woocommerce_checkout_phone_field',
	);

	const STATES = array( 'required', 'optional', 'hidden' );

	const BLOCK_TYPES = array(
		'radio'    => 'select',
		'textarea' => 'text',
	);

	/**
	 * Where WooCommerce's checkout document holds what a rule reads (SPEC §15 item 8, step 1; pinned by
	 * WooCommerceContractTest). A kind not in it is not enforced: category ids are not in the document.
	 */
	const DOCUMENT_PATHS = array(
		'value_contact' => array( 'customer', 'additional_fields' ),
		'value_address' => array( 'customer', 'billing_address' ),
		'value_order'   => array( 'checkout', 'additional_fields' ),
		'product_ids'   => array( 'cart', 'items' ),
	);

	/**
	 * Hook registration, the option filters and the label save.
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'save_labels' ), 10, 2 );
		// Priority 11: after WooCommerce persists the additional fields. In WooCommerce 11.4.2,
		// src/StoreApi/Utilities/CheckoutTrait.php calls persist_additional_fields_for_order() at line 337 and
		// fires this action at line 379, in the same update_order_from_request() call. Also after save_labels.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'drop_hidden_values' ), 11, 2 );
		foreach ( self::OPTIONS as $option ) {
			add_filter( 'option_' . $option, array( self::class, 'filter_option' ), 10, 2 );
			add_filter( 'default_option_' . $option, array( self::class, 'filter_option' ), 10, 2 );
		}
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		remove_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'save_labels' ), 10 );
		remove_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'drop_hidden_values' ), 11 );
		foreach ( self::OPTIONS as $option ) {
			remove_filter( 'option_' . $option, array( self::class, 'filter_option' ), 10 );
			remove_filter( 'default_option_' . $option, array( self::class, 'filter_option' ), 10 );
		}
	}

	/**
	 * Register each stored field, in creation order.
	 */
	public static function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! Store::is_saved() ) {
			return;
		}
		$fields = Store::fields();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['key'], $field['type'], $field['location'] ) || ! is_string( $field['key'] ) ) {
				continue;
			}
			/**
			 * Filters the arguments passed to woocommerce_register_additional_checkout_field().
			 *
			 * @param array<string, mixed> $args  The arguments.
			 * @param array<mixed>         $field The stored definition.
			 */
			$args = apply_filters( 'perfcf_field_args', self::args( $field, $fields ), $field );
			woocommerce_register_additional_checkout_field( $args );
		}
	}

	/**
	 * Arguments for one field.
	 *
	 * @param array<mixed> $field  Stored definition.
	 * @param array<mixed> $fields All stored definitions.
	 * @return array<string, mixed>
	 */
	private static function args( array $field, array $fields ) {
		$type = self::block_type( $field['type'] );
		$args = array(
			'id'                => 'perfcf/' . $field['key'],
			'label'             => is_string( $field['label'] ?? null ) ? $field['label'] : '',
			'location'          => $field['location'],
			'type'              => $type,
			// A live rule that can't be written with pinned paths keeps v0.2: shown, never required.
			'required'          => ! empty( $field['required'] ) && ! self::has_rule( $field, $fields ),
			'validate_callback' => static function ( $value ) use ( $field ) {
				// Empty and required is WooCommerce's own message.
				if ( '' === $value || null === $value ) {
					return null;
				}
				$result = Definition::validate_value( array_merge( $field, array( 'required' => false ) ), $value );
				return $result instanceof WP_Error ? $result : null;
			},
			'sanitize_callback' => static function ( $value ) use ( $field ) {
				$result = Definition::validate_value( array_merge( $field, array( 'required' => false ) ), $value );
				return $result instanceof WP_Error ? $value : $result;
			},
		);
		if ( 'select' === $type ) {
			$args['options'] = array();
			foreach ( is_array( $field['options'] ?? null ) ? $field['options'] : array() as $option ) {
				$args['options'][] = array(
					'value' => $option,
					'label' => $option,
				);
			}
		}
		if ( ! empty( $field['placeholder'] ) && in_array( $type, array( 'text', 'select' ), true ) ) {
			$args['placeholder'] = $field['placeholder'];
		}
		$rules = self::rules_for( $field, $fields, self::DOCUMENT_PATHS );
		if ( null !== $rules ) {
			unset( $args['required'] );
			$args = array_merge( $args, $rules );
		}
		return $args;
	}

	/**
	 * Whether the field's live rule is written as `hidden` and `required` rules for WooCommerce.
	 *
	 * @param array<mixed> $field  Stored definition.
	 * @param array<mixed> $fields All stored definitions.
	 */
	public static function enforced( array $field, array $fields ): bool {
		return null !== self::rules_for( $field, $fields, self::DOCUMENT_PATHS );
	}

	/**
	 * The `hidden` (and, for a required field, `required`) JSON Schema rules for the field's condition and cart rule,
	 * or null when it has none or any part needs a path that `$paths` lacks. Built from the definition only.
	 *
	 * @param array<mixed>            $field  Stored definition.
	 * @param array<mixed>            $fields All stored definitions.
	 * @param array<string, string[]> $paths  Document paths by kind, as DOCUMENT_PATHS.
	 * @return array<string, mixed>|null
	 */
	public static function rules_for( array $field, array $fields, array $paths ) {
		$parts     = array();
		$condition = Rules::condition( $field, $fields );
		if ( null !== $condition ) {
			$part = self::condition_rule( $condition, $fields, $paths );
			if ( null === $part ) {
				return null;
			}
			$parts[] = $part;
		}
		if ( Rules::has_cart_rule( $field ) ) {
			$part = self::cart_rule( $field, $paths );
			if ( null === $part ) {
				return null;
			}
			$parts[] = $part;
		}
		if ( array() === $parts ) {
			return null;
		}
		$rule  = 1 === count( $parts ) ? $parts[0] : array( 'allOf' => $parts );
		$rules = array(
			'hidden' => array(
				'type' => 'object',
				'not'  => $rule,
			),
		);
		if ( ! empty( $field['required'] ) ) {
			$rules['required'] = array_merge( array( 'type' => 'object' ), $rule );
		}
		return $rules;
	}

	/**
	 * The schema for a condition: the source's value, read as `Rules::condition_holds()` reads it.
	 *
	 * @param array<string, string> $condition Normalised condition.
	 * @param array<mixed>          $fields    All stored definitions.
	 * @param array<mixed>          $paths     Document paths.
	 * @return array<string, mixed>|null
	 */
	private static function condition_rule( array $condition, array $fields, array $paths ) {
		$source = null;
		foreach ( $fields as $candidate ) {
			if ( is_array( $candidate ) && ( $candidate['key'] ?? null ) === $condition['field'] ) {
				$source = $candidate;
			}
		}
		$path  = is_array( $source ) && is_string( $source['location'] ?? null ) ? ( $paths[ 'value_' . $source['location'] ] ?? null ) : null;
		$id    = 'perfcf/' . $condition['field'];
		$tests = array(
			'is'          => array( array( 'const' => $condition['value'] ), true ),
			'is_not'      => array( array( 'not' => array( 'const' => $condition['value'] ) ), false ),
			'any'         => array( array( 'minLength' => 1 ), true ),
			'empty'       => array( array( 'maxLength' => 0 ), false ),
			'checked'     => array( array( 'const' => true ), true ),
			'not_checked' => array( array( 'not' => array( 'const' => true ) ), false ),
		);
		if ( null === $path || ! isset( $tests[ $condition['test'] ] ) ) {
			return null;
		}
		list( $value, $present ) = $tests[ $condition['test'] ];
		$leaf                    = array( 'properties' => array( $id => $value ) );
		if ( $present ) {
			$leaf['required'] = array( $id );
		}
		foreach ( array_reverse( $path ) as $key ) {
			$leaf = array( 'properties' => array( $key => $leaf ) );
		}
		return $leaf;
	}

	/**
	 * The schema for a cart rule: the cart holds one of the products or categories (SPEC F13, "or"); null when it
	 * names a variable product.
	 *
	 * @param array<mixed> $field The field.
	 * @param array<mixed> $paths Document paths.
	 * @return array<string, mixed>|null
	 */
	private static function cart_rule( array $field, array $paths ) {
		// The document lists a variation by its own id, never its parent's (SPEC §15 item 8): not pinned (F15).
		if ( ! empty( $field['cart']['variable'] ) ) {
			return null;
		}
		$any   = array();
		$kinds = array(
			'products'   => 'product_ids',
			'categories' => 'category_ids',
		);
		foreach ( $kinds as $kind => $path_kind ) {
			$ids = isset( $field['cart'][ $kind ] ) && is_array( $field['cart'][ $kind ] ) ? array_values( array_filter( array_map( 'intval', $field['cart'][ $kind ] ) ) ) : array();
			if ( array() === $ids ) {
				continue;
			}
			if ( ! isset( $paths[ $path_kind ] ) ) {
				return null;
			}
			$leaf = array( 'contains' => array( 'enum' => $ids ) );
			foreach ( array_reverse( $paths[ $path_kind ] ) as $key ) {
				$leaf = array(
					'properties' => array( $key => $leaf ),
					'required'   => array( $key ),
				);
			}
			$any[] = $leaf;
		}
		return 1 === count( $any ) ? $any[0] : array( 'anyOf' => $any );
	}

	/**
	 * The block checkout has four types: a radio is drawn as a select and a textarea as a text field. The stored
	 * definition keeps its own type, so the value rules are the classic ones.
	 *
	 * @param string $type Stored type.
	 * @return string
	 */
	private static function block_type( $type ) {
		return self::BLOCK_TYPES[ $type ] ?? $type;
	}

	/**
	 * Whether the stored field has a live condition (its source still exists) or a cart rule.
	 *
	 * @param array<mixed> $field  Stored definition.
	 * @param array<mixed> $fields All stored definitions.
	 */
	private static function has_rule( array $field, array $fields ): bool {
		return null !== Rules::condition( $field, $fields ) || Rules::has_cart_rule( $field );
	}

	/**
	 * The option value to use: our stored state, or WooCommerce's when the state is default (SPEC §15 item 1).
	 *
	 * @param mixed  $value  WooCommerce's value.
	 * @param string $option Option name.
	 * @return mixed
	 */
	public static function filter_option( $value, $option = '' ) {
		$core  = array_search( $option, self::OPTIONS, true );
		$state = false === $core || ! Store::is_saved() ? 'default' : ( Store::core()[ $core ]['state'] ?? 'default' );
		return in_array( $state, self::STATES, true ) ? $state : $value;
	}

	/**
	 * Adds the labels as placed for each added field the shopper filled, to the one `_perfcf_labels` row.
	 *
	 * @param mixed $order   The order being created.
	 * @param mixed $request The Store API request.
	 */
	public static function save_labels( $order, $request ): void {
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) || ! $request instanceof \WP_REST_Request ) {
			return;
		}
		$sent   = self::sent_values( $request );
		$labels = array();
		foreach ( Store::fields() as $field ) {
			if ( ! is_array( $field ) || ! is_string( $field['key'] ?? null ) || ! is_string( $field['label'] ?? null ) ) {
				continue;
			}
			if ( isset( $sent[ 'perfcf/' . $field['key'] ] ) && '' !== $sent[ 'perfcf/' . $field['key'] ] ) {
				$labels[ $field['key'] ] = $field['label'];
			}
		}
		if ( array() !== $labels ) {
			$order->update_meta_data( Save::LABELS_META, $labels );
		}
	}

	/**
	 * Drops the stored value (and its label) of an enforced field whose rule does not apply to the order's values and
	 * the cart now (SPEC F15). Never refuses the order. Nothing is read when no field is enforced.
	 *
	 * @param mixed $order   The order being created.
	 * @param mixed $request The Store API request.
	 */
	public static function drop_hidden_values( $order, $request ): void {
		if ( ! is_object( $order ) || ! method_exists( $order, 'delete_meta_data' ) || ! method_exists( $order, 'get_meta' ) || ! method_exists( $order, 'update_meta_data' ) || ! $request instanceof \WP_REST_Request ) {
			return;
		}
		$fields   = Store::fields();
		$enforced = array();
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && is_string( $field['key'] ?? null ) && self::enforced( $field, $fields ) ) {
				$enforced[] = $field;
			}
		}
		if ( array() === $enforced ) {
			return;
		}
		$values = array();
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && is_string( $field['key'] ?? null ) ) {
				$values[ $field['key'] ] = (string) call_user_func( array( $order, 'get_meta' ), self::meta_groups( $field )[0] . $field['key'] );
			}
		}
		$cart   = Filter::cart();
		$labels = call_user_func( array( $order, 'get_meta' ), Save::LABELS_META );
		$labels = is_array( $labels ) ? $labels : array();
		$had    = $labels;
		foreach ( $enforced as $field ) {
			if ( Rules::applies( $field, $values, $cart, $fields ) ) {
				continue;
			}
			foreach ( self::meta_groups( $field ) as $prefix ) {
				$order->delete_meta_data( $prefix . $field['key'] );
			}
			unset( $labels[ $field['key'] ] );
		}
		if ( $labels !== $had ) {
			call_user_func( array( $order, 'update_meta_data' ), Save::LABELS_META, $labels );
		}
	}

	/**
	 * The meta key prefixes WooCommerce stores a field's value under: the billing one first (the value a rule reads).
	 *
	 * @param array<mixed> $field Stored definition.
	 * @return string[]
	 */
	private static function meta_groups( array $field ): array {
		return 'address' === ( $field['location'] ?? '' )
			? array( '_wc_billing/perfcf/', '_wc_shipping/perfcf/' )
			: array( '_wc_other/perfcf/' );
	}

	/**
	 * Every additional-field value in the request: contact and order fields, and both address forms.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return array<string, mixed>
	 */
	private static function sent_values( \WP_REST_Request $request ) {
		$sent = array();
		foreach ( array( 'additional_fields', 'billing_address', 'shipping_address' ) as $part ) {
			$data = $request[ $part ];
			if ( is_array( $data ) ) {
				$sent = array_merge( $sent, $data );
			}
		}
		return $sent;
	}
}
