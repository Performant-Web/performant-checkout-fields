<?php
/**
 * Tests for the classic checkout save.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Performant\CheckoutFields\Fields\Store;
use WC_Order;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Classic\Save through WooCommerce's own validation and the two checkout hooks (SPEC §12 F5 row).
 */
class ClassicSaveTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		wc_load_cart();
		$this->store( array() );
	}

	public function tear_down() {
		$_POST = array();
		if ( function_exists( 'WC' ) ) {
			WC()->cart->empty_cart();
			remove_all_filters( 'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION );
			$property = new \ReflectionProperty( WC()->checkout(), 'fields' );
			$property->setAccessible( true );
			$property->setValue( WC()->checkout(), null );
		}
		delete_option( Store::OPTION );
		Store::flush();
		parent::tear_down();
	}

	public function test_required_field_posted_empty_has_one_error() {
		$this->store( array( $this->field( 'po_number', 'order', 'text', array( 'required' => true ) ) ) );

		$messages = $this->validate( array( 'perfcf_po_number' => '' ) );

		$this->assertSame( 1, count( array_keys( $messages, 'PO number is a required field.', true ) ), implode( ' | ', $messages ) );
	}

	public function test_value_is_stored_as_plain_text_with_its_label() {
		$this->store( array( $this->field( 'po_number', 'order' ) ) );

		$order = $this->place( array( 'perfcf_po_number' => '<b>x</b>' ) );

		$this->assertSame( 'x', $order->get_meta( '_perfcf_po_number' ) );
		$this->assertSame( array( 'po_number' => 'PO number' ), $order->get_meta( '_perfcf_labels' ) );
	}

	/**
	 * An invalid value adds WooCommerce's or our error, naming the field.
	 *
	 * @dataProvider invalid_values
	 *
	 * @param array  $field    The stored field.
	 * @param mixed  $posted   The posted value.
	 * @param string $expected The message.
	 */
	public function test_invalid_value_adds_an_error_naming_the_field( array $field, $posted, $expected ) {
		$this->store( array( $field ) );

		$messages = $this->validate( array( 'perfcf_' . $field['key'] => $posted ) );

		$this->assertContains( $expected, $messages, implode( ' | ', $messages ) );
	}

	public function invalid_values() {
		return array(
			'select value not among its options' => array( $this->field( 'colour', 'order', 'select', array( 'options' => array( 'Red', 'Blue' ) ) ), 'Green', 'Colour: choose one of the options.' ),
			'unchecked required checkbox'        => array( $this->field( 'agree', 'order', 'checkbox', array( 'required' => true ) ), '', 'Agree is a required field.' ),
			'1,001-character text value'         => array( $this->field( 'note', 'contact' ), str_repeat( 'a', 1001 ), 'Note is too long. Use 1,000 characters or fewer.' ),
			'radio value not among its options'  => array( $this->field( 'contact_by', 'order', 'radio', array( 'options' => array( 'Email', 'Phone' ) ) ), 'Fax', 'Contact by: choose one of the options.' ),
			'1,001-character textarea value'     => array( $this->field( 'delivery_note', 'order', 'textarea' ), str_repeat( 'a', 1001 ), 'Delivery note is too long. Use 1,000 characters or fewer.' ),
		);
	}

	public function test_textarea_is_stored_with_its_line_breaks_and_without_tags() {
		$this->store( array( $this->field( 'delivery_note', 'order', 'textarea' ) ) );

		$order = $this->place( array( 'perfcf_delivery_note' => "مرحبا\nسطر ثان <b>x</b>" ) );

		$this->assertSame( "مرحبا\nسطر ثان x", $order->get_meta( '_perfcf_delivery_note' ) );
	}

	public function test_required_radio_posted_empty_has_one_error() {
		$this->store(
			array(
				$this->field(
					'contact_by',
					'order',
					'radio',
					array(
						'required' => true,
						'options'  => array( 'Email', 'Phone' ),
					)
				),
			)
		);

		$messages = $this->validate( array( 'perfcf_contact_by' => '' ) );

		$this->assertSame( 1, count( array_keys( $messages, 'Contact by is a required field.', true ) ), implode( ' | ', $messages ) );
	}

	public function test_valid_values_add_no_error() {
		$this->store(
			array(
				$this->field( 'colour', 'order', 'select', array( 'options' => array( 'Red', 'Blue' ) ) ),
				$this->field( 'agree', 'order', 'checkbox', array( 'required' => true ) ),
				$this->field( 'note', 'contact' ),
			)
		);

		$messages = $this->validate(
			array(
				'perfcf_colour' => 'Blue',
				'perfcf_agree'  => '1',
				'perfcf_note'   => str_repeat( 'a', 1000 ),
			)
		);

		$this->assertSame( array(), preg_grep( '/^(Colour|Agree|Note)\b/', $messages ) );
	}

	public function test_address_field_stores_shipping_value_only_with_a_different_shipping_address() {
		$this->store( array( $this->field( 'unit_code', 'address' ) ) );

		$different = $this->place(
			array(
				'ship_to_different_address' => true,
				'perfcf_unit_code'          => 'B-1',
				'perfcf_shipping_unit_code' => 'S-2',
			)
		);
		$same      = $this->place(
			array(
				'ship_to_different_address' => false,
				'perfcf_unit_code'          => 'B-1',
			)
		);

		$this->assertSame( 'B-1', $different->get_meta( '_perfcf_unit_code' ) );
		$this->assertSame( 'S-2', $different->get_meta( '_perfcf_shipping_unit_code' ) );
		$this->assertSame( 'B-1', $same->get_meta( '_perfcf_unit_code' ) );
		$this->assertFalse( $same->meta_exists( '_perfcf_shipping_unit_code' ) );
	}

	public function test_empty_optional_fields_write_no_meta() {
		$this->store( array( $this->field( 'po_number', 'order' ), $this->field( 'agree', 'order', 'checkbox' ) ) );

		$order = $this->place(
			array(
				'perfcf_po_number' => '',
				'perfcf_agree'     => '',
			)
		);

		$this->assertFalse( $order->meta_exists( '_perfcf_po_number' ) );
		$this->assertFalse( $order->meta_exists( '_perfcf_agree' ) );
		$this->assertFalse( $order->meta_exists( '_perfcf_labels' ) );
	}

	public function test_ticked_checkbox_stores_1() {
		$this->store( array( $this->field( 'agree', 'order', 'checkbox' ) ) );

		$order = $this->place( array( 'perfcf_agree' => 1 ) );

		$this->assertSame( '1', $order->get_meta( '_perfcf_agree' ) );
	}

	/**
	 * Values read back the same with HPOS and with legacy storage (SPEC §15 item 5).
	 *
	 * @dataProvider storages
	 *
	 * @param bool   $hpos       Whether HPOS is on.
	 * @param string $data_store The order data store expected.
	 */
	public function test_values_read_back_with_either_order_storage( $hpos, $data_store ) {
		$this->use_hpos( $hpos );
		$this->store( array( $this->field( 'po_number', 'order' ) ) );

		$order = $this->place( array( 'perfcf_po_number' => 'PO-7' ) );

		$this->assertSame( $data_store, $order->get_data_store()->get_current_class_name() );
		$this->assertSame( 'PO-7', $order->get_meta( '_perfcf_po_number' ) );
		$this->assertSame( array( 'po_number' => 'PO number' ), $order->get_meta( '_perfcf_labels' ) );
	}

	public function storages() {
		return array(
			'HPOS'           => array( true, 'Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore' ),
			'legacy storage' => array( false, 'WC_Order_Data_Store_CPT' ),
		);
	}

	/**
	 * SPEC §10: one extra query per added field that has a value, plus one for the labels.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_order_with_three_added_fields_adds_one_query_per_value_and_one_for_labels( $hpos ) {
		global $wpdb;
		$this->use_hpos( $hpos );
		$fields = array( $this->field( 'po_number', 'order' ), $this->field( 'note', 'contact' ), $this->field( 'agree', 'order', 'checkbox' ) );
		$data   = array(
			'perfcf_po_number' => 'PO-7',
			'perfcf_note'      => 'Leave at the door',
			'perfcf_agree'     => 1,
		);
		$this->place( $data ); // Warm the caches both runs share.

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
		$this->store( array() );
		$before  = $wpdb->num_queries;
		$started = microtime( true );
		$this->place( $data );
		$without      = $wpdb->num_queries - $before;
		$without_time = microtime( true ) - $started;

		$this->store( $fields );
		$before  = $wpdb->num_queries;
		$started = microtime( true );
		$this->place( $data );
		$with      = $wpdb->num_queries - $before;
		$with_time = microtime( true ) - $started;

		fwrite( STDOUT, sprintf( "\nOrder with three added fields (%s): %+d queries, %+.1f ms\n", $hpos ? 'HPOS' : 'legacy', $with - $without, ( $with_time - $without_time ) * 1000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->assertSame( 3 + 1, $with - $without );
	}

	public function test_a_field_whose_condition_does_not_hold_is_neither_required_nor_stored() {
		$this->store( $this->tax_fields( 'customer_type' ) );

		$private = $this->validate_codes(
			array(
				'perfcf_customer_type' => 'Private',
				'perfcf_tax_id'        => '',
			)
		);
		$order   = $this->place(
			array(
				'perfcf_customer_type' => 'Private',
				'perfcf_tax_id'        => '123',
			)
		);

		$this->assertNotContains( 'perfcf_tax_id_required', $private );
		$this->assertFalse( $order->meta_exists( '_perfcf_tax_id' ) );
		$this->assertArrayNotHasKey( 'tax_id', (array) $order->get_meta( '_perfcf_labels' ) );
		$this->assertSame( 'Private', $order->get_meta( '_perfcf_customer_type' ) );
	}

	public function test_a_field_whose_condition_holds_keeps_woocommerces_required_error() {
		$this->store( $this->tax_fields( 'customer_type' ) );

		$codes = $this->validate_codes(
			array(
				'perfcf_customer_type' => 'Business',
				'perfcf_tax_id'        => '',
			)
		);

		$this->assertContains( 'perfcf_tax_id_required', $codes );
	}

	public function test_a_deleted_source_makes_the_field_behave_as_having_no_condition() {
		$fields = $this->tax_fields( 'gone' );
		$this->store( $fields );

		$codes = $this->validate_codes( array( 'perfcf_tax_id' => '' ) );
		$order = $this->place( array( 'perfcf_tax_id' => '123' ) );

		$this->assertContains( 'perfcf_tax_id_required', $codes );
		$this->assertSame( '123', $order->get_meta( '_perfcf_tax_id' ) );
	}

	public function test_a_field_with_a_cart_rule_and_a_condition_applies_only_when_both_hold() {
		$product = $this->product();
		$fields  = $this->tax_fields( 'customer_type' );

		$fields[1]['cart'] = array(
			'products'   => array( $product ),
			'categories' => array(),
		);
		$this->store( $fields );
		$business = array(
			'perfcf_customer_type' => 'Business',
			'perfcf_tax_id'        => '123',
		);
		$private  = array(
			'perfcf_customer_type' => 'Private',
			'perfcf_tax_id'        => '123',
		);

		$no_product = $this->place( $business );
		WC()->cart->add_to_cart( $product );
		$both        = $this->place( $business );
		$no_business = $this->place( $private );

		$this->assertFalse( $no_product->meta_exists( '_perfcf_tax_id' ) );
		$this->assertSame( '123', $both->get_meta( '_perfcf_tax_id' ) );
		$this->assertFalse( $no_business->meta_exists( '_perfcf_tax_id' ) );
	}

	/**
	 * SPEC §10 "Order placed with rules": prints the extra queries and time; the queries stay within one per value,
	 * one for the labels and the cart read's 10.
	 */
	public function test_order_with_a_category_rule_stays_within_the_budget() {
		global $wpdb;
		$gifts = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Gifts',
			)
		);
		WC()->cart->add_to_cart( $this->product( array( $gifts ) ) );
		$fields = array(
			$this->field(
				'gift_message',
				'order',
				'text',
				array(
					'cart' => array(
						'products'   => array(),
						'categories' => array( $gifts ),
					),
				)
			),
		);
		$data   = array( 'perfcf_gift_message' => 'Happy birthday' );
		$this->place( $data );
		add_filter(
			'pre_wp_unique_post_slug',
			static function ( $override, $slug ) {
				return $slug;
			},
			10,
			2
		);

		$this->store( array() );
		$before  = $wpdb->num_queries;
		$started = microtime( true );
		$this->place( $data );
		$without      = $wpdb->num_queries - $before;
		$without_time = microtime( true ) - $started;

		$this->store( $fields );
		wp_cache_flush();
		$before  = $wpdb->num_queries;
		$started = microtime( true );
		$order   = $this->place( $data );
		$with    = $wpdb->num_queries - $before;
		$time    = microtime( true ) - $started;

		fwrite( STDOUT, sprintf( "\nOrder placed with a category rule: %+d queries, %+.1f ms\n", $with - $without, ( $time - $without_time ) * 1000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->assertSame( 'Happy birthday', $order->get_meta( '_perfcf_gift_message' ) );
		$this->assertLessThanOrEqual( 1 + 1 + 10, $with - $without );
	}

	/**
	 * "Customer type" and "Tax ID", required and shown only when the type is "Business".
	 *
	 * @param string $source The key the condition reads.
	 * @return array<int, array<mixed>>
	 */
	private function tax_fields( $source ) {
		return array(
			$this->field( 'customer_type', 'order', 'select', array( 'options' => array( 'Private', 'Business' ) ) ),
			$this->field(
				'tax_id',
				'order',
				'text',
				array(
					'label'     => 'Tax ID',
					'required'  => true,
					'condition' => array(
						'field' => $source,
						'test'  => 'is',
						'value' => 'Business',
					),
				)
			),
		);
	}

	private function product( array $categories = array() ) {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Rule product' );
		$product->set_regular_price( '5' );
		$product->set_category_ids( $categories );
		return $product->save();
	}

	/**
	 * The error codes WooCommerce's checkout validation, with our hooks, leaves on a posted form.
	 *
	 * @param array<string, mixed> $post The posted form.
	 * @return string[]
	 */
	private function validate_codes( array $post ) {
		$_POST    = $post;
		$checkout = WC()->checkout();
		$data     = $checkout->get_posted_data();
		$errors   = new WP_Error();
		$method   = new \ReflectionMethod( $checkout, 'validate_checkout' );
		$method->setAccessible( true );
		$method->invokeArgs( $checkout, array( &$data, &$errors ) );
		return $errors->get_error_codes();
	}

	/**
	 * Runs WooCommerce's checkout validation, which fires our hook, on a posted form.
	 *
	 * @param array<string, mixed> $post The posted form.
	 * @return string[] The error messages.
	 */
	private function validate( array $post ) {
		$_POST    = $post;
		$checkout = WC()->checkout();
		$data     = $checkout->get_posted_data();
		$errors   = new WP_Error();
		$method   = new \ReflectionMethod( $checkout, 'validate_checkout' );
		$method->setAccessible( true );
		$method->invokeArgs( $checkout, array( &$data, &$errors ) );
		return array_map( 'wp_strip_all_tags', $errors->get_error_messages() );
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

	/**
	 * Switches the order storage for this test. Read through a filter: WooCommerce refuses to change the stored
	 * setting while the two order tables are out of sync, as the test's own orders leave them.
	 *
	 * @param bool $on Whether HPOS is on.
	 */
	private function use_hpos( $on ) {
		wc_get_container()->get( DataSynchronizer::class )->create_database_tables();
		$value = $on ? 'yes' : 'no';
		add_filter(
			'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION,
			static function () use ( $value ) {
				return $value;
			}
		);
	}

	private function store( array $fields ) {
		update_option( Store::OPTION, array( 'fields' => $fields ), true );
		Store::flush();
		$property = new \ReflectionProperty( WC()->checkout(), 'fields' );
		$property->setAccessible( true );
		$property->setValue( WC()->checkout(), null );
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
