<?php
/**
 * Tests for the block checkout registration.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use Performant\CheckoutFields\Blocks\Register;
use Performant\CheckoutFields\Fields\Store;
use WP_Error;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Blocks\Register: registration, the three option filters and the Store API checkout (SPEC §12 F3, F6 rows).
 */
class BlocksRegisterTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		Register::unregister();
		Register::register();
		WC()->countries = new \WC_Countries();
		$this->store( array() );
	}

	public function tear_down() {
		if ( function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$fields = Package::container()->get( CheckoutFields::class );
			foreach ( array( 'po_number', 'size', 'nick', 'contact_pref', 'notes' ) as $key ) {
				$fields->deregister_checkout_field( 'perfcf/' . $key );
			}
			Register::unregister();
			remove_all_filters( 'perfcf_field_args' );
			foreach ( Register::OPTIONS as $option ) {
				delete_option( $option );
			}
		}
		delete_option( Store::OPTION );
		Store::flush();
		if ( function_exists( 'WC' ) ) {
			WC()->countries = new \WC_Countries();
		}
		parent::tear_down();
	}

	public function test_a_stored_field_is_registered_with_its_id_and_location() {
		$this->store( array( $this->field( 'po_number', 'order', 'text', array( 'required' => true ) ) ) );

		Register::register_fields();

		$fields = Package::container()->get( CheckoutFields::class );
		$this->assertSame( 'order', $fields->get_field_location( 'perfcf/po_number' ) );
	}

	public function test_the_args_filter_is_honoured() {
		$this->store( array( $this->field( 'po_number', 'order' ) ) );
		add_filter(
			'perfcf_field_args',
			static function ( $args ) {
				$args['label'] = 'Purchase order';
				return $args;
			}
		);

		Register::register_fields();

		$data = Package::container()->get( CheckoutFields::class )->get_additional_fields();
		$this->assertSame( 'Purchase order', $data['perfcf/po_number']['label'] );
	}

	public function test_no_stored_fields_registers_nothing() {
		Register::register_fields();

		$this->assertSame( '', Package::container()->get( CheckoutFields::class )->get_field_location( 'perfcf/po_number' ) );
	}

	public function test_hidden_state_filters_the_option_and_never_writes_it() {
		update_option( 'woocommerce_checkout_phone_field', 'required' );
		$this->set_core( 'phone', 'hidden' );

		$this->assertSame( 'hidden', get_option( 'woocommerce_checkout_phone_field' ) );
		remove_filter( 'option_woocommerce_checkout_phone_field', array( Register::class, 'filter_option' ), 10 );
		$this->assertSame( 'required', get_option( 'woocommerce_checkout_phone_field' ) );
	}

	public function test_hidden_state_applies_when_the_row_is_absent() {
		delete_option( 'woocommerce_checkout_company_field' );
		$this->set_core( 'company', 'required' );

		$this->assertSame( 'required', get_option( 'woocommerce_checkout_company_field' ) );
	}

	public function test_default_state_returns_woocommerces_value() {
		update_option( 'woocommerce_checkout_address_2_field', 'optional' );
		$this->set_core( 'address_2', 'default' );

		$this->assertSame( 'optional', get_option( 'woocommerce_checkout_address_2_field' ) );
	}

	public function test_validate_callback_refuses_a_select_value_outside_its_options() {
		$this->store( array( $this->field( 'size', 'order', 'select', array( 'options' => array( 'Small', 'Large' ) ) ) ) );
		Register::register_fields();

		$result = $this->checkout( array( 'perfcf/size' => 'Huge' ) );

		$this->assertSame( 400, $result->get_status(), wp_json_encode( $result->get_data() ) );
		$this->assertSame( 'perfcf/size', $result->get_data()['data']['details']['additional_fields']['data']['key'] );
	}

	public function test_required_field_missing_is_refused_and_creates_no_order() {
		$this->store( array( $this->field( 'po_number', 'order', 'text', array( 'required' => true ) ) ) );
		Register::register_fields();

		$result = $this->checkout( array( 'perfcf/po_number' => '' ) );

		$this->assertSame( 400, $result->get_status(), wp_json_encode( $result->get_data() ) );
		$this->assertStringContainsString( 'PO number', wp_json_encode( $result->get_data() ) );
	}

	public function test_a_radio_registers_as_a_select_with_its_options() {
		$args = $this->registered_args( $this->field( 'contact_pref', 'contact', 'radio', array( 'options' => array( 'Email', 'Phone' ) ) ) );

		$this->assertSame( 'select', $args['type'] );
		$this->assertSame(
			array(
				array(
					'value' => 'Email',
					'label' => 'Email',
				),
				array(
					'value' => 'Phone',
					'label' => 'Phone',
				),
			),
			$args['options']
		);
	}

	public function test_a_textarea_registers_as_a_text_field_with_its_placeholder() {
		$args = $this->registered_args( $this->field( 'notes', 'order', 'textarea', array( 'placeholder' => 'Gate codes' ) ) );

		$this->assertSame( 'text', $args['type'] );
		$this->assertSame( 'Gate codes', $args['placeholder'] );
	}

	public function test_a_field_with_a_condition_or_a_cart_rule_registers_as_optional() {
		$conditional = $this->registered_args(
			$this->field(
				'po_number',
				'order',
				'text',
				array(
					'required'  => true,
					'condition' => array( 'field' => 'size' ),
				)
			)
		);
		$cart        = $this->registered_args(
			$this->field(
				'nick',
				'order',
				'text',
				array(
					'required' => true,
					'cart'     => array(
						'products'   => array( 7 ),
						'categories' => array(),
					),
				)
			)
		);
		$plain       = $this->registered_args( $this->field( 'size', 'order', 'text', array( 'required' => true ) ) );

		$this->assertFalse( $conditional['required'] );
		$this->assertFalse( $cart['required'] );
		$this->assertTrue( $plain['required'] );
	}

	public function test_a_mapped_radio_refuses_a_value_outside_its_options() {
		$args = $this->registered_args( $this->field( 'contact_pref', 'contact', 'radio', array( 'options' => array( 'Email', 'Phone' ) ) ) );

		$this->assertInstanceOf( WP_Error::class, call_user_func( $args['validate_callback'], 'Fax' ) );
		$this->assertNull( call_user_func( $args['validate_callback'], 'Phone' ) );
	}

	public function test_a_mapped_textarea_refuses_more_than_1000_characters() {
		$args = $this->registered_args( $this->field( 'notes', 'order', 'textarea' ) );

		$this->assertInstanceOf( WP_Error::class, call_user_func( $args['validate_callback'], str_repeat( 'a', 1001 ) ) );
		$this->assertNull( call_user_func( $args['validate_callback'], str_repeat( 'a', 1000 ) ) );
	}

	public function test_company_required_without_a_company_is_refused() {
		$this->set_core( 'company', 'required' );

		$result = $this->checkout( array() );

		$this->assertSame( 400, $result->get_status(), wp_json_encode( $result->get_data() ) );
	}

	public function test_a_valid_request_stores_the_value_and_the_label_as_placed() {
		$this->store( array( $this->field( 'po_number', 'order', 'text', array( 'required' => true ) ) ) );
		Register::register_fields();

		$result = $this->checkout( array( 'perfcf/po_number' => 'PO-1' ) );

		$this->assertSame( 200, $result->get_status(), wp_json_encode( $result->get_data() ) );
		$order = wc_get_order( $result->get_data()['order_id'] );
		$this->assertSame( 'PO-1', $order->get_meta( '_wc_other/perfcf/po_number' ) );
		$this->assertSame( array( 'po_number' => 'PO number' ), $order->get_meta( '_perfcf_labels' ) );
	}

	/**
	 * SPEC §10: one extra query per added field that has a value, plus one for the labels.
	 */
	public function test_a_store_api_order_adds_one_query_per_value_and_one_for_labels() {
		global $wpdb;
		$data    = array(
			'perfcf/po_number' => 'PO-7',
			'perfcf/size'      => 'Large',
		);
		$billing = array( 'perfcf/nick' => 'Sam' );
		$fields  = array( $this->field( 'po_number', 'order' ), $this->field( 'size', 'contact' ), $this->field( 'nick', 'address' ) );
		// Legacy storage gives every order made in the same minute the same slug, and WordPress looks once more for
		// each one already there: keep that growth out of the comparison.
		add_filter(
			'pre_wp_unique_post_slug',
			static function ( $override, $slug ) {
				return $slug;
			},
			10,
			2
		);
		// Warm the caches both runs share: the first orders cost more than the ones after.
		$this->place_counting( array() );
		$this->place_counting( array() );
		$this->place_counting( array() );
		$without = $this->place_counting( array() );

		$this->store( $fields );
		Register::register_fields();
		$this->place_counting( $data, $billing ); // Warm what only fields touch.
		$with = $this->place_counting( $data, $billing );

		fwrite( STDOUT, sprintf( "\nStore API order with three added fields: %+d queries, %+.1f ms\n", $with[0] - $without[0], ( $with[1] - $without[1] ) * 1000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		// WooCommerce copies the billing address to shipping on a virtual cart and stores the address value under both
		// (_wc_billing/ and _wc_shipping/), so it costs two queries: 2 + 1 + 1 values, plus 1 for the labels.
		$this->assertSame( 4 + 1, $with[0] - $without[0] );
	}

	/**
	 * Places a Store API order and measures it.
	 *
	 * @param array<string, string> $additional Additional field values.
	 * @param array<string, string> $billing    Address-location values, sent in the billing address.
	 * @return array{0: int, 1: float} Queries run and seconds taken.
	 */
	private function place_counting( array $additional, array $billing = array() ) {
		global $wpdb;
		$before  = $wpdb->num_queries;
		$started = microtime( true );
		$result  = $this->checkout( $additional, $billing );
		$this->assertSame( 200, $result->get_status(), wp_json_encode( $result->get_data() ) );
		return array( $wpdb->num_queries - $before, microtime( true ) - $started );
	}

	/**
	 * Places a Store API checkout with one virtual product in the cart.
	 *
	 * @param array<string, string> $additional Additional field values.
	 * @param array<string, string> $billing    Address-location values, sent in the billing address.
	 * @return \WP_REST_Response
	 */
	private function checkout( array $additional, array $billing = array() ) {
		wc_load_cart();
		update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes' ) );
		WC()->payment_gateways()->init();
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->set_virtual( true );
		$product->save();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id() );

		$address = array(
			'first_name' => 'Sam',
			'last_name'  => 'Shopper',
			'address_1'  => '1 High Street',
			'city'       => 'London',
			'postcode'   => 'SW1A 1AA',
			'country'    => 'GB',
			'email'      => 'shopper@example.com',
			'phone'      => '02079460000',
		);
		$address = array_merge( $address, $billing );
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params(
			array(
				'billing_address'   => $address,
				'payment_method'    => 'cheque',
				'additional_fields' => $additional,
			)
		);
		return rest_do_request( $request );
	}

	/**
	 * The arguments Register passes to WooCommerce for one stored field, captured at the perfcf_field_args filter.
	 *
	 * @param array<string, mixed> $field Stored definition.
	 * @return array<string, mixed>
	 */
	private function registered_args( array $field ) {
		$captured = null;
		$this->store( array( $field ) );
		add_filter(
			'perfcf_field_args',
			static function ( $args ) use ( &$captured ) {
				$captured = $args;
				return $args;
			}
		);

		Register::register_fields();

		return $captured;
	}

	private function set_core( $name, $state ) {
		$this->store( array(), array( $name => array( 'state' => $state ) ) );
	}

	private function store( array $fields, array $core = array() ) {
		update_option(
			Store::OPTION,
			array(
				'version' => 1,
				'fields'  => $fields,
				'core'    => $core,
			)
		);
		Store::flush();
	}

	private function field( $key, $location, $type = 'text', array $extra = array() ) {
		return array_merge(
			array(
				'key'         => $key,
				'type'        => $type,
				'label'       => 'po_number' === $key ? 'PO number' : ucfirst( str_replace( '_', ' ', $key ) ),
				'location'    => $location,
				'required'    => false,
				'placeholder' => '',
				'options'     => array(),
			),
			$extra
		);
	}
}
