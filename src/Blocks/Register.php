<?php
/**
 * Registers the added fields with the block checkout and applies the core-field settings to it.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Blocks;

use Performant\CheckoutFields\Classic\Save;
use Performant\CheckoutFields\Fields\Definition;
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
	 * Hook registration, the option filters and the label save.
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'save_labels' ), 10, 2 );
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
		foreach ( Store::fields() as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['key'], $field['type'], $field['location'] ) || ! is_string( $field['key'] ) ) {
				continue;
			}
			/**
			 * Filters the arguments passed to woocommerce_register_additional_checkout_field().
			 *
			 * @param array<string, mixed> $args  The arguments.
			 * @param array<mixed>         $field The stored definition.
			 */
			$args = apply_filters( 'perfcf_field_args', self::args( $field ), $field );
			woocommerce_register_additional_checkout_field( $args );
		}
	}

	/**
	 * Arguments for one field.
	 *
	 * @param array<mixed> $field Stored definition.
	 * @return array<string, mixed>
	 */
	private static function args( array $field ) {
		$type = self::block_type( $field['type'] );
		$args = array(
			'id'                => 'perfcf/' . $field['key'],
			'label'             => is_string( $field['label'] ?? null ) ? $field['label'] : '',
			'location'          => $field['location'],
			'type'              => $type,
			// Rules are classic-only: a field that is shown or skipped by one can't be required on the block checkout.
			'required'          => ! empty( $field['required'] ) && ! self::has_rule( $field ),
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
		return $args;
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
	 * Whether the stored field has a condition or a cart rule (the stored keys exist only when a rule is set).
	 *
	 * @param array<mixed> $field Stored definition.
	 */
	private static function has_rule( array $field ): bool {
		return isset( $field['condition'] ) || isset( $field['cart'] );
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
