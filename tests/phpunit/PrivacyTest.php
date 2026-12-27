<?php
/**
 * Tests for the personal data exporter and eraser.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Privacy;
use WC_Order;
use WP_UnitTestCase;

/**
 * Covers Privacy (SPEC F9, §12 F9 row, §13).
 */
class PrivacyTest extends WP_UnitTestCase {

	const EMAIL = 'shopper@example.com';

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		Store::save(
			array(
				'fields' => array(
					array(
						'key'         => 'po_number',
						'type'        => 'text',
						'label'       => 'PO number',
						'location'    => 'order',
						'required'    => false,
						'placeholder' => '',
						'options'     => array(),
					),
				),
			)
		);
		Store::flush();
	}

	public function tear_down() {
		delete_option( Store::OPTION );
		Store::flush();
		parent::tear_down();
	}

	public function test_registers_exporter_and_eraser() {
		$this->assertArrayHasKey( Privacy::ID, Privacy::add_exporter( array() ) );
		$this->assertArrayHasKey( Privacy::ID, Privacy::add_eraser( array() ) );
		$this->assertTrue( is_callable( Privacy::add_exporter( array() )[ Privacy::ID ]['callback'] ) );
		$this->assertTrue( is_callable( Privacy::add_eraser( array() )[ Privacy::ID ]['callback'] ) );
	}

	public function test_export_has_one_labelled_item_per_order_with_values() {
		$first  = $this->order( self::EMAIL, array( '_perfcf_po_number' => 'A-1' ), array( 'po_number' => 'PO as placed' ) );
		$second = $this->order( self::EMAIL, array( '_perfcf_po_number' => 'B-2' ), array( 'po_number' => 'PO as placed' ) );
		$this->order( self::EMAIL, array(), array() );

		$export = Privacy::export( self::EMAIL, 1 );

		$this->assertTrue( $export['done'] );
		$this->assertCount( 2, $export['data'] );
		$item = $export['data'][0];
		$this->assertSame( 'perfcf-checkout-fields', $item['group_id'] );
		$this->assertSame( 'Checkout fields', $item['group_label'] );
		$this->assertSame( 'perfcf-order-' . $first->get_id(), $item['item_id'] );
		$this->assertSame(
			array(
				array(
					'name'  => 'Order',
					'value' => $first->get_order_number(),
				),
				array(
					'name'  => 'PO as placed',
					'value' => 'A-1',
				),
			),
			$item['data']
		);
		$this->assertSame( 'perfcf-order-' . $second->get_id(), $export['data'][1]['item_id'] );
	}

	public function test_export_includes_the_users_orders_under_another_billing_email() {
		$user_id = self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
		$order   = $this->order( 'other@example.com', array( '_perfcf_po_number' => 'U-1' ), array( 'po_number' => 'PO' ) );
		$order->set_customer_id( $user_id );
		$order->save();

		$this->assertSame( array( 'perfcf-order-' . $order->get_id() ), wp_list_pluck( Privacy::export( self::EMAIL, 1 )['data'], 'item_id' ) );
	}

	public function test_export_pages_by_fifty_in_id_order_without_repeats() {
		$ids = array();
		for ( $i = 0; $i < 51; $i++ ) {
			$ids[] = $this->order( self::EMAIL, array( '_perfcf_po_number' => (string) $i ), array( 'po_number' => 'PO' ) )->get_id();
		}

		$page1 = Privacy::export( self::EMAIL, 1 );
		$page2 = Privacy::export( self::EMAIL, 2 );

		$this->assertFalse( $page1['done'] );
		$this->assertTrue( $page2['done'] );
		$seen = array_merge( wp_list_pluck( $page1['data'], 'item_id' ), wp_list_pluck( $page2['data'], 'item_id' ) );
		$this->assertSame(
			array_map(
				static function ( $id ) {
					return 'perfcf-order-' . $id;
				},
				$ids
			),
			$seen
		);
	}

	public function test_erase_removes_values_only_and_leaves_other_customers_alone() {
		$order = $this->order( self::EMAIL, array( '_perfcf_po_number' => 'A-1' ), array( 'po_number' => 'PO' ) );
		$order->set_billing_first_name( 'Ann' );
		$order->set_billing_address_1( '1 Main St' );
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();
		$order->add_product( $product, 2 );
		$order->calculate_totals();
		$order->save();
		$total = $order->get_total();
		$other = $this->order( 'someone@example.com', array( '_perfcf_po_number' => 'Z-9' ), array( 'po_number' => 'PO' ) );

		$result = Privacy::erase( self::EMAIL, 1 );

		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertSame( array(), $result['messages'] );
		$this->assertTrue( $result['done'] );
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( array(), perfcf_get_order_values( $order ) );
		$this->assertSame( array( 'po_number' => 'PO' ), $order->get_meta( '_perfcf_labels' ) );
		$this->assertSame( $total, $order->get_total() );
		$this->assertCount( 1, $order->get_items() );
		$this->assertSame( 'Ann', $order->get_billing_first_name() );
		$this->assertSame( '1 Main St', $order->get_billing_address_1() );
		$this->assertSame( 'Z-9', perfcf_get_order_values( $other->get_id() )[0]['value'] );
	}

	public function test_radio_and_textarea_values_are_exported_and_erased_with_the_rest_of_the_order() {
		$order = $this->order(
			self::EMAIL,
			array(
				'_perfcf_size'         => 'Large',
				'_perfcf_note'         => "line one\nline two",
				'_perfcf_other_plugin' => 'keep',
			),
			array(
				'size' => 'Size',
				'note' => 'Note',
			)
		);

		$fields = Privacy::export( self::EMAIL, 1 )['data'][0]['data'];
		$this->assertContains(
			array(
				'name'  => 'Size',
				'value' => 'Large',
			),
			$fields
		);
		$this->assertContains(
			array(
				'name'  => 'Note',
				'value' => "line one\nline two",
			),
			$fields
		);

		$this->assertTrue( Privacy::erase( self::EMAIL, 1 )['items_removed'] );

		$order = wc_get_order( $order->get_id() );
		$this->assertSame( array(), perfcf_get_order_values( $order ) );
		$this->assertSame( '', $order->get_meta( '_perfcf_size' ) );
		$this->assertSame( '', $order->get_meta( '_perfcf_note' ) );
		$this->assertSame( 'keep', $order->get_meta( '_perfcf_other_plugin' ) );
		$this->assertSame( self::EMAIL, $order->get_billing_email() );
		$this->assertSame(
			array(
				'size' => 'Size',
				'note' => 'Note',
			),
			$order->get_meta( '_perfcf_labels' )
		);
	}

	public function test_erase_removes_block_checkout_meta_and_reports_nothing_when_nothing_to_remove() {
		$order = $this->order(
			self::EMAIL,
			array(
				'_wc_other/perfcf/po_number' => 'B-7',
				'_wc_billing/perfcf/unit'    => 'A1',
				'_wc_shipping/perfcf/unit'   => 'B2',
				'_perfcf_shipping_unit'      => 'B2',
			),
			array(
				'po_number' => 'PO',
				'unit'      => 'Unit',
			)
		);

		$this->assertTrue( Privacy::erase( self::EMAIL, 1 )['items_removed'] );

		$order = wc_get_order( $order->get_id() );
		foreach ( array( '_wc_other/perfcf/po_number', '_wc_billing/perfcf/unit', '_wc_shipping/perfcf/unit', '_perfcf_shipping_unit' ) as $key ) {
			$this->assertSame( '', $order->get_meta( $key ), $key );
		}
		$this->assertFalse( Privacy::erase( self::EMAIL, 1 )['items_removed'] );
	}

	public function test_policy_text_says_what_is_stored_and_that_nothing_is_sent() {
		$text = Privacy::policy_text();

		$this->assertStringContainsString( 'as order data on this site', $text );
		$this->assertStringContainsString( 'not sent anywhere', $text );
	}

	/**
	 * A saved order with a billing email, meta and labels as placed.
	 *
	 * @param string $email  Billing email.
	 * @param array  $meta   Meta key => value.
	 * @param array  $labels Labels as placed.
	 * @return WC_Order
	 */
	private function order( $email, array $meta, array $labels ) {
		$order = new WC_Order();
		$order->set_billing_email( $email );
		foreach ( $meta as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		if ( array() !== $labels ) {
			$order->update_meta_data( '_perfcf_labels', $labels );
		}
		$order->save();
		return wc_get_order( $order->get_id() );
	}
}
