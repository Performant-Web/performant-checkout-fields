<?php
/**
 * Contract tests: how WooCommerce reads the cart and the classic validation errors, as SPEC §15 items 7 and 10 record it.
 *
 * These pin WooCommerce's behaviour, not ours. Skipped when WooCommerce is not loaded.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use ReflectionMethod;
use ReflectionProperty;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_Error;
use WP_UnitTestCase;

/**
 * One test method per fact in SPEC §15 items 7 and 10.
 */
class CartContractTest extends WP_UnitTestCase {

	/**
	 * Skip unless WooCommerce is loaded.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Cart' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
	}

	/**
	 * Empty the cart and the posted values.
	 */
	protected function tearDown(): void {
		WC()->cart->empty_cart();
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Item 7: a cart item for a variation holds the parent id as product_id and the variation id as variation_id.
	 */
	public function test_a_variation_in_the_cart_carries_its_parent_id(): void {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Contract shirt' );
		$parent->set_attributes( array( $attribute ) );
		$parent_id = $parent->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( '10' );
		$variation->set_status( 'publish' );
		$variation_id = $variation->save();
		WC_Product_Variable::sync( $parent_id );

		$key = WC()->cart->add_to_cart( $parent_id, 1, $variation_id, array( 'attribute_size' => 'S' ) );
		$this->assertNotFalse( $key );

		$item = WC()->cart->get_cart_item( $key );
		$this->assertSame( $parent_id, $item['product_id'] );
		$this->assertSame( $variation_id, $item['variation_id'] );
	}

	/**
	 * Item 7: wc_get_product_cat_ids() returns a product's categories and their ancestors.
	 */
	public function test_product_category_ids_include_ancestors(): void {
		$gifts     = self::factory()->term->create_and_get(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Gifts',
			)
		);
		$christmas = self::factory()->term->create_and_get(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Christmas',
				'parent'   => $gifts->term_id,
			)
		);

		$product = new \WC_Product_Simple();
		$product->set_name( 'Contract bauble' );
		$product->set_category_ids( array( $christmas->term_id ) );
		$product_id = $product->save();

		$ids = wc_get_product_cat_ids( $product_id );
		$this->assertContains( $christmas->term_id, $ids );
		$this->assertContains( $gifts->term_id, $ids );
	}

	/**
	 * Item 10: a required added field posted empty gets the code <key>_required, and removing that code leaves no error.
	 */
	public function test_removing_the_required_code_leaves_no_error(): void {
		$add = static function () {
			// Only this field, so no core field's own required error is in the result.
			return array(
				'order' => array(
					'perfcf_tax_id' => array(
						'label'    => 'Tax ID',
						'required' => true,
						'type'     => 'text',
					),
				),
			);
		};
		add_filter( 'woocommerce_checkout_fields', $add );

		$checkout = WC()->checkout();
		// WooCommerce builds the field list once; drop it so the filter above is applied.
		$fields = perfcf_accessible( new ReflectionProperty( $checkout, 'fields' ) );
		$fields->setValue( $checkout, null );
		$data     = $checkout->get_posted_data();
		$errors   = new WP_Error();
		$validate = perfcf_accessible( new ReflectionMethod( $checkout, 'validate_posted_data' ) );
		$validate->invokeArgs( $checkout, array( &$data, &$errors ) );
		remove_filter( 'woocommerce_checkout_fields', $add );

		$this->assertContains( 'perfcf_tax_id_required', $errors->get_error_codes() );

		$errors->remove( 'perfcf_tax_id_required' );
		$this->assertSame( array(), $errors->get_error_codes() );
		$this->assertFalse( $errors->has_errors() );
	}
}
