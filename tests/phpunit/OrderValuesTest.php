<?php
/**
 * Tests for the order values reader and its public function.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use WC_Order;
use WP_UnitTestCase;

/**
 * Covers Orders\Values, Api and perfcf_get_order_values() (SPEC F6, F8).
 */
class OrderValuesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$this->store( array() );
	}

	public function tear_down() {
		remove_all_filters( 'perfcf_order_values' );
		delete_option( Store::OPTION );
		Store::flush();
		parent::tear_down();
	}

	public function test_classic_order_returns_values_in_label_order_with_checkbox_as_yes() {
		$this->store( array( $this->field( 'po_number', 'order' ), $this->field( 'gift', 'order', 'checkbox' ) ) );
		$order = $this->order(
			array(
				'_perfcf_gift'      => '1',
				'_perfcf_po_number' => '12',
				'_perfcf_labels'    => array(
					'po_number' => 'PO number',
					'gift'      => 'Gift',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'key'   => 'po_number',
					'label' => 'PO number',
					'value' => '12',
				),
				array(
					'key'   => 'gift',
					'label' => 'Gift',
					'value' => 'Yes',
				),
			),
			perfcf_get_order_values( $order )
		);
	}

	public function test_block_order_value_is_returned_with_its_label() {
		$this->store( array( $this->field( 'po_number', 'order' ) ) );
		$order = $this->order(
			array(
				'_wc_other/perfcf/po_number' => '77',
				'_perfcf_labels'             => array( 'po_number' => 'PO number' ),
			)
		);

		$values = perfcf_get_order_values( $order->get_id() );

		$this->assertCount( 1, $values );
		$this->assertSame( 'po_number', $values[0]['key'] );
		$this->assertSame( 'PO number', $values[0]['label'] );
		$this->assertSame( '77', $values[0]['value'] );
	}

	public function test_address_field_gives_a_second_shipping_entry() {
		$this->store( array( $this->field( 'unit', 'address' ) ) );
		$order = $this->order(
			array(
				'_perfcf_unit'          => 'A1',
				'_perfcf_shipping_unit' => 'B2',
				'_perfcf_labels'        => array( 'unit' => 'Unit' ),
			)
		);

		$values = perfcf_get_order_values( $order );

		$this->assertSame( array( 'unit', 'shipping_unit' ), wp_list_pluck( $values, 'key' ) );
		$this->assertSame( array( 'A1', 'B2' ), wp_list_pluck( $values, 'value' ) );
		$this->assertSame( 'Unit (shipping)', $values[1]['label'] );
	}

	public function test_deleted_field_is_still_returned_as_placed() {
		$this->store( array( $this->field( 'po_number', 'order' ) ) );
		$order = $this->order(
			array(
				'_perfcf_po_number' => '12',
				'_perfcf_labels'    => array( 'po_number' => 'PO number' ),
			)
		);
		Store::delete_field( 'po_number' );

		$values = perfcf_get_order_values( $order );

		$this->assertSame( 'PO number', $values[0]['label'] );
		$this->assertSame( '12', $values[0]['value'] );
	}

	public function test_label_falls_back_to_current_field_then_key() {
		$this->store( array( $this->field( 'po_number', 'order' ) ) );
		$order = $this->order(
			array(
				'_perfcf_po_number' => '12',
				'_perfcf_other'     => 'x',
				'_perfcf_labels'    => array(
					'po_number' => '',
					'other'     => '',
				),
			)
		);

		$this->assertSame( array( 'PO number', 'other' ), wp_list_pluck( perfcf_get_order_values( $order ), 'label' ) );
	}

	public function test_filter_can_add_an_entry_and_a_string_result_gives_an_empty_list() {
		$order = $this->order( array() );
		add_filter(
			'perfcf_order_values',
			static function ( $values ) {
				$values[] = array(
					'key'   => 'x',
					'label' => 'X',
					'value' => 'y',
				);
				return $values;
			}
		);
		$this->assertSame( array( 'x' ), wp_list_pluck( perfcf_get_order_values( $order ), 'key' ) );

		remove_all_filters( 'perfcf_order_values' );
		add_filter( 'perfcf_order_values', '__return_empty_string' );
		$this->assertSame( array(), perfcf_get_order_values( $order ) );
	}

	public function test_non_orders_give_an_empty_list() {
		$post_id = self::factory()->post->create();

		$this->assertSame( array(), perfcf_get_order_values( $post_id ) );
		$this->assertSame( array(), perfcf_get_order_values( null ) );
	}

	/**
	 * Makes a saved order with the given meta.
	 *
	 * @param array $meta Meta key => value.
	 * @return WC_Order
	 */
	private function order( array $meta ) {
		$order = new WC_Order();
		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		$order->save();
		return wc_get_order( $order->get_id() );
	}

	private function store( array $fields ) {
		Store::save( array( 'fields' => $fields ) );
		Store::flush();
	}

	private function field( $key, $location, $type = 'text' ) {
		return array(
			'key'         => $key,
			'type'        => $type,
			'label'       => 'po_number' === $key ? 'PO number' : ucfirst( $key ),
			'location'    => $location,
			'required'    => false,
			'placeholder' => '',
			'options'     => array(),
		);
	}
}
