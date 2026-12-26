<?php
/**
 * Test-only express payment method (SPEC §15 item 2, F7). tests/ never ships (.distignore).
 *
 * Like an express button it takes the order without showing our added fields: it is available on the
 * classic and block checkouts, needs no card form, and completes the payment at once. A spec copies this
 * file into wp-content/mu-plugins and removes it afterwards.
 *
 * @package Performant\CheckoutFields
 */

add_action(
	'woocommerce_loaded',
	static function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		/**
		 * A gateway that marks the order paid without asking for anything.
		 */
		class Perfcf_Test_Express_Gateway extends WC_Payment_Gateway {

			/**
			 * Set the gateway's identity.
			 */
			public function __construct() {
				$this->id           = 'perfcf-test-express';
				$this->method_title = 'Test express';
				$this->title        = 'Test express';
				$this->has_fields   = false;
				$this->enabled      = 'yes';
				$this->supports     = array( 'products' );
			}

			/**
			 * Take the payment and send the shopper to the thank-you page.
			 *
			 * @param int $order_id The order.
			 * @return array
			 */
			public function process_payment( $order_id ) {
				$order = wc_get_order( $order_id );
				$order->payment_complete();
				return array(
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				);
			}
		}

		add_filter(
			'woocommerce_payment_gateways',
			static function ( $gateways ) {
				$gateways[] = 'Perfcf_Test_Express_Gateway';
				return $gateways;
			}
		);
	},
	10
);
