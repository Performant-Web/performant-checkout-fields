<?php
/**
 * Tests for Express\Guard (SPEC F7), with the test express method from #28.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Express\Guard;
use Performant\CheckoutFields\Fields\Store;
use WC_Order;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers the screen warning and the classic express request (SPEC §12 F7 row).
 */
class ExpressGuardTest extends WP_UnitTestCase {

	const FIXTURE = __DIR__ . '/../e2e/fixtures/test-express-gateway.php';

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		wc_load_cart();
		$this->load_test_gateway();
		$this->store( array() );
	}

	public function tear_down() {
		$_POST = array();
		unset( $_GET['tab'] );
		if ( function_exists( 'WC' ) ) {
			unset( WC()->payment_gateways()->payment_gateways[ Guard::TEST_GATEWAY ] );
			$this->reset_checkout_fields();
		}
		delete_option( Store::OPTION );
		Store::flush();
		parent::tear_down();
	}

	public function test_warning_names_the_required_field_when_the_express_method_is_on() {
		$this->store( array( $this->field( 'po_number', true ), $this->field( 'gift_note', false ) ) );

		$out = $this->render_added_tab();

		$this->assertStringContainsString( 'data-perfcf-express-warning', $out );
		$this->assertStringContainsString( 'Express payment buttons (Apple Pay, Google Pay, PayPal) don&#039;t show added fields. Required fields: PO number.', $out );
	}

	public function test_no_warning_with_the_express_method_off() {
		$this->store( array( $this->field( 'po_number', true ) ) );
		WC()->payment_gateways()->payment_gateways[ Guard::TEST_GATEWAY ]->enabled = 'no';

		$this->assertStringNotContainsString( 'data-perfcf-express-warning', $this->render_added_tab() );
	}

	public function test_no_warning_with_only_optional_fields() {
		$this->store( array( $this->field( 'gift_note', false ) ) );

		$this->assertStringNotContainsString( 'data-perfcf-express-warning', $this->render_added_tab() );
	}

	public function test_express_request_without_the_required_field_places_the_order_marked_not_collected() {
		$this->store( array( $this->field( 'po_number', true ) ) );

		list( $data, $messages ) = $this->validate( $this->post( Guard::TEST_GATEWAY ) );
		$this->assertSame( array(), $messages );

		$order = $this->place( $data );
		$this->assertGreaterThan( 0, $order->get_id() );
		$this->assertSame( array( 'po_number' ), $order->get_meta( Guard::NOT_COLLECTED ) );
	}

	public function test_normal_checkout_without_the_required_field_is_still_refused() {
		$this->store( array( $this->field( 'po_number', true ) ) );

		list( , $messages ) = $this->validate( $this->post( 'cod' ) );

		$this->assertContains( 'PO number is a required field.', $messages );
	}

	public function test_express_request_with_the_field_posted_empty_is_still_refused() {
		$this->store( array( $this->field( 'po_number', true ) ) );

		list( , $messages ) = $this->validate( $this->post( Guard::TEST_GATEWAY, array( 'perfcf_po_number' => '' ) ) );

		$this->assertContains( 'PO number is a required field.', $messages );
	}

	public function test_express_request_without_a_conditioned_field_that_does_not_apply_marks_nothing() {
		$tax_id              = $this->field( 'tax_id', true );
		$tax_id['condition'] = array(
			'field' => 'customer_type',
			'test'  => 'is',
			'value' => 'Business',
		);
		$this->store( array( $this->field( 'customer_type', false ), $tax_id ) );

		list( $data, $messages ) = $this->validate( $this->post( Guard::TEST_GATEWAY ) );
		$order                   = $this->place( $data );

		$this->assertSame( array(), $messages );
		$this->assertFalse( $order->meta_exists( Guard::NOT_COLLECTED ) );
	}

	public function test_only_optional_fields_leave_the_order_as_without_the_guard() {
		$this->store( array( $this->field( 'gift_note', false ) ) );
		$post = $this->post( Guard::TEST_GATEWAY );

		list( $data ) = $this->validate( $post );
		$with         = $this->place( $data )->get_meta_data();

		Guard::unregister();
		list( $data ) = $this->validate( $post );
		$without      = $this->place( $data )->get_meta_data();
		Guard::register();

		$this->assertSame( $this->meta_keys( $without ), $this->meta_keys( $with ) );
		$this->assertNotContains( Guard::NOT_COLLECTED, $this->meta_keys( $with ) );
	}

	/**
	 * Defines the #28 test gateway (its file registers it on woocommerce_loaded, which has fired) and adds it to
	 * WooCommerce's loaded gateways.
	 */
	private function load_test_gateway() {
		if ( ! class_exists( 'Perfcf_Test_Express_Gateway', false ) ) {
			require_once self::FIXTURE;
			$file = realpath( self::FIXTURE );
			foreach ( $GLOBALS['wp_filter']['woocommerce_loaded']->callbacks[10] ?? array() as $callback ) {
				if ( $callback['function'] instanceof \Closure && ( new \ReflectionFunction( $callback['function'] ) )->getFileName() === $file ) {
					( $callback['function'] )();
				}
			}
		}
		WC()->payment_gateways()->payment_gateways[ Guard::TEST_GATEWAY ] = new \Perfcf_Test_Express_Gateway();
	}

	private function render_added_tab() {
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( Screen::CAPABILITY );
		wp_set_current_user( $admin->ID );
		$_GET['tab'] = 'added';
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	/**
	 * A classic checkout post without our fields, as an express button sends it.
	 *
	 * @param string               $method The payment method.
	 * @param array<string, mixed> $extra  More posted values.
	 * @return array<string, mixed>
	 */
	private function post( $method, array $extra = array() ) {
		return array_merge(
			array(
				'billing_first_name' => 'Ada',
				'billing_last_name'  => 'Lovelace',
				'billing_email'      => 'shopper@example.com',
				'billing_phone'      => '0123456789',
				'billing_country'    => 'GB',
				'billing_address_1'  => '1 Main Street',
				'billing_city'       => 'London',
				'billing_postcode'   => 'SW1A 1AA',
				'payment_method'     => $method,
			),
			$extra
		);
	}

	/**
	 * Runs WooCommerce's checkout validation, which ends with woocommerce_after_checkout_validation.
	 *
	 * @param array<string, mixed> $post The posted values.
	 * @return array{0: array<string, mixed>, 1: array<int, string>} The posted data and the error messages.
	 */
	private function validate( array $post ) {
		$_POST    = $post;
		$checkout = WC()->checkout();
		$data     = $checkout->get_posted_data();
		$errors   = new WP_Error();
		$method   = new \ReflectionMethod( $checkout, 'validate_checkout' );
		$method->setAccessible( true );
		$method->invokeArgs( $checkout, array( &$data, &$errors ) );
		return array( $data, array_map( 'wp_strip_all_tags', $errors->get_error_messages() ) );
	}

	/**
	 * Creates an order the way WooCommerce's checkout does: the hook, then the order's own save.
	 *
	 * @param array<string, mixed> $data The posted checkout data.
	 * @return WC_Order The order, read back from storage.
	 */
	private function place( array $data ) {
		$order = new WC_Order();
		$order->set_billing_email( 'shopper@example.com' );
		do_action( 'woocommerce_checkout_create_order', $order, $data ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$order->save();
		return wc_get_order( $order->get_id() );
	}

	private function meta_keys( array $meta ) {
		$keys = array_map(
			static function ( $item ) {
				return $item->key;
			},
			$meta
		);
		sort( $keys );
		return $keys;
	}

	private function store( array $fields ) {
		update_option( Store::OPTION, array( 'fields' => $fields ), true );
		Store::flush();
		$this->reset_checkout_fields();
	}

	private function reset_checkout_fields() {
		$property = new \ReflectionProperty( WC()->checkout(), 'fields' );
		$property->setAccessible( true );
		$property->setValue( WC()->checkout(), null );
	}

	private function field( $key, $required ) {
		return array(
			'key'         => $key,
			'type'        => 'text',
			'label'       => 'po_number' === $key ? 'PO number' : 'Gift note',
			'location'    => 'order',
			'required'    => $required,
			'placeholder' => '',
			'options'     => array(),
		);
	}
}
