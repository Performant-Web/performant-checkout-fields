<?php
/**
 * Express payment buttons and required added fields.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Express;

use Performant\CheckoutFields\Classic\Save;
use Performant\CheckoutFields\Fields\Definition;
use Performant\CheckoutFields\Fields\Store;
use WP_Error;

/**
 * `Express\Guard` (SPEC §9 component 12, F7). An express button (Apple Pay, Google Pay, PayPal) takes the order
 * without showing our fields. The owner is told on our screen; on the classic checkout, where our required flag is
 * what refuses the order, an express payment goes through and the missing fields are recorded as not collected
 * (§6 item 5: never a failed payment we caused). On the block checkout WooCommerce refuses it; nothing changes there.
 */
final class Guard {

	const NOT_COLLECTED = '_perfcf_not_collected';

	/**
	 * The test express method (tests/e2e/fixtures/test-express-gateway.php). Real gateways' settings were not
	 * checked (SPEC §15 item 2), so none is guessed; `perfcf_express_methods` can add gateway ids.
	 */
	const TEST_GATEWAY = 'perfcf-test-express';

	/**
	 * Hook the classic checkout, after `Classic\Save` (priority 10).
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'release' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'mark' ), 20, 2 );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_action( 'woocommerce_after_checkout_validation', array( self::class, 'release' ), 20 );
		remove_action( 'woocommerce_checkout_create_order', array( self::class, 'mark' ), 20 );
	}

	/**
	 * The Added fields tab's warning; '' when no added field is required or no express method is active.
	 *
	 * @return string
	 */
	public static function warning() {
		$labels = self::required();
		if ( array() === $labels || ! self::express_active() ) {
			return '';
		}
		return sprintf(
			/* translators: %s: the required added fields' labels, comma-separated. */
			__( 'Express payment buttons (Apple Pay, Google Pay, PayPal) don\'t show added fields. Required fields: %s.', 'performant-checkout-fields-for-woocommerce' ),
			implode( ', ', $labels )
		) . ' ' . __( 'On the classic checkout those orders are placed with the fields empty and marked "Not collected"; on the block checkout WooCommerce refuses the payment, and the shopper has to use the checkout form.', 'performant-checkout-fields-for-woocommerce' );
	}

	/**
	 * On an express request, drops WooCommerce's required-field error for each required added field the request
	 * left out, so the payment isn't refused for a field the shopper never saw.
	 *
	 * @param mixed $data   The posted checkout data.
	 * @param mixed $errors WooCommerce's errors for this checkout.
	 */
	public static function release( $data, $errors ): void {
		if ( ! $errors instanceof WP_Error ) {
			return;
		}
		foreach ( self::missing( $data ) as $key ) {
			$errors->remove( 'perfcf_' . $key . '_required' );
		}
	}

	/**
	 * Records on the order which required added fields an express request left out.
	 *
	 * @param mixed $order The order being created.
	 * @param mixed $data  The posted checkout data.
	 */
	public static function mark( $order, $data ): void {
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}
		$missing = self::missing( $data );
		if ( array() !== $missing ) {
			$order->update_meta_data( self::NOT_COLLECTED, $missing );
		}
	}

	/**
	 * Whether an express method is enabled. Loads the gateways, so it is called only on our screen and on a
	 * checkout request (SPEC §10).
	 *
	 * @return bool
	 */
	public static function express_active() {
		foreach ( self::methods() as $id ) {
			if ( self::is_enabled( $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Keys of the required added fields an express request left out: the payment method is an enabled express
	 * method, the field applies, and its key is absent from the request (SPEC §15 item 2). Empty for any other request.
	 *
	 * @param mixed $data The posted checkout data.
	 * @return array<int, string>
	 */
	private static function missing( $data ) {
		$method = is_array( $data ) && isset( $data['payment_method'] ) && is_string( $data['payment_method'] ) ? $data['payment_method'] : '';
		if ( ! in_array( $method, self::methods(), true ) || ! self::is_enabled( $method ) ) {
			return array();
		}
		$missing = array();
		// A field that doesn't apply would not have been shown: it isn't missing (SPEC F7, §6 item 5).
		$required = array_diff( array_keys( self::required() ), Save::not_applying( $data ) );
		foreach ( $required as $key ) {
			// WooCommerce checked the nonce before validation; get_posted_data() can't tell absent from empty.
			if ( ! array_key_exists( 'perfcf_' . $key, $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$missing[] = $key;
			}
		}
		return $missing;
	}

	/**
	 * The required added fields' labels, by key.
	 *
	 * @return array<string, string>
	 */
	private static function required() {
		$labels = array();
		foreach ( Store::fields() as $field ) {
			if ( ! is_array( $field ) || empty( $field['required'] ) || ! isset( $field['key'], $field['location'] ) || ! is_string( $field['key'] ) ) {
				continue;
			}
			if ( in_array( $field['location'], Definition::LOCATIONS, true ) ) {
				$labels[ $field['key'] ] = isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : $field['key'];
			}
		}
		return $labels;
	}

	/**
	 * The gateway ids treated as express methods.
	 *
	 * @return array<int, string>
	 */
	private static function methods() {
		/**
		 * Filters the payment gateway ids treated as express payment buttons.
		 *
		 * @param string[] $ids Gateway ids.
		 */
		$ids = (array) apply_filters( 'perfcf_express_methods', array( self::TEST_GATEWAY ) );
		return array_values( array_filter( $ids, 'is_string' ) );
	}

	/**
	 * Whether a gateway is registered and enabled.
	 *
	 * @param string $id Gateway id.
	 * @return bool
	 */
	private static function is_enabled( $id ) {
		if ( ! function_exists( 'WC' ) ) {
			return false;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		return isset( $gateways[ $id ] ) && is_object( $gateways[ $id ] ) && 'yes' === ( $gateways[ $id ]->enabled ?? '' );
	}
}
