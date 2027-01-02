<?php
/**
 * Contract tests: what WooCommerce's block and classic checkouts do, as SPEC §15 item 1 records it.
 *
 * These pin WooCommerce's behaviour, not ours. A failure means WooCommerce changed a fact the plugin relies on.
 * Test fields use the id namespace perfcf-test/, never perfcf/. Skipped when WooCommerce is not loaded.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils;
use Automattic\WooCommerce\StoreApi\Routes\V1\Checkout;
use Performant\CheckoutFields\Blocks\Register;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * One test method per fact in SPEC §15 item 1.
 */
class WooCommerceContractTest extends WP_UnitTestCase {

	/**
	 * Field ids registered by a test, removed again in tear down.
	 *
	 * @var string[]
	 */
	private $registered = array();

	/**
	 * Skip unless WooCommerce's block checkout services are loaded.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! class_exists( Package::class ) || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
	}

	/**
	 * Remove the fields a test registered, so one test's fields do not leak into the next.
	 */
	protected function tearDown(): void {
		foreach ( $this->registered as $id ) {
			Package::container()->get( CheckoutFields::class )->deregister_checkout_field( $id );
		}
		$this->registered = array();
		parent::tearDown();
	}

	/**
	 * Register a test field and remember its id for tear down.
	 *
	 * @param array $options Field options, as woocommerce_register_additional_checkout_field() takes them.
	 */
	private function register( array $options ): void {
		woocommerce_register_additional_checkout_field( $options );
		$this->registered[] = $options['id'];
	}

	/**
	 * Fact 1 and 2: registration on woocommerce_init works, and the four types are accepted in all three locations.
	 */
	public function test_each_type_registers_in_each_location_without_notice(): void {
		$this->assertGreaterThan( 0, did_action( 'woocommerce_init' ) );
		$types     = array( 'text', 'select', 'checkbox', 'date' );
		$locations = array( 'contact', 'address', 'order' );

		foreach ( $types as $type ) {
			foreach ( $locations as $location ) {
				$id      = "perfcf-test/{$type}-{$location}";
				$options = array(
					'id'       => $id,
					'label'    => 'Test',
					'location' => $location,
					'type'     => $type,
				);
				if ( 'select' === $type ) {
					$options['options'] = array(
						array(
							'value' => 'a',
							'label' => 'A',
						),
					);
				}
				$this->register( $options );

				$this->assertSame( $location, Package::container()->get( CheckoutFields::class )->get_field_location( $id ), "{$type} in {$location}" );
			}
		}
	}

	/**
	 * Fact 3: one id cannot be registered in two locations; the second registration is refused with a notice.
	 */
	public function test_one_id_cannot_be_registered_in_two_locations(): void {
		$id = 'perfcf-test/once';
		$this->register(
			array(
				'id'       => $id,
				'label'    => 'Once',
				'location' => 'order',
			)
		);

		$this->setExpectedIncorrectUsage( 'woocommerce_register_additional_checkout_field' );
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => $id,
				'label'    => 'Once',
				'location' => 'contact',
			)
		);

		$this->assertSame( 'order', Package::container()->get( CheckoutFields::class )->get_field_location( $id ) );
	}

	/**
	 * Fact 3, second half: an address field is listed for the address location and stores a value under both billing and shipping.
	 */
	public function test_an_address_field_is_in_both_address_forms(): void {
		$id = 'perfcf-test/both-forms';
		$this->register(
			array(
				'id'       => $id,
				'label'    => 'Both',
				'location' => 'address',
			)
		);
		$storage = Package::container()->get( CheckoutFields::class );
		$this->assertArrayHasKey( $id, $storage->get_fields_for_location( 'address' ) );

		$order = wc_create_order();
		$storage->persist_field_for_order( $id, 'billing-value', $order, 'billing', false );
		$storage->persist_field_for_order( $id, 'shipping-value', $order, 'shipping', false );
		$order->save();

		$this->assertSame( 'billing-value', $order->get_meta( "_wc_billing/{$id}", true ) );
		$this->assertSame( 'shipping-value', $order->get_meta( "_wc_shipping/{$id}", true ) );
	}

	/**
	 * Fact 4: within one location, fields are listed in registration order.
	 */
	public function test_fields_in_one_location_follow_registration_order(): void {
		$this->register(
			array(
				'id'       => 'perfcf-test/fact4-b',
				'label'    => 'B',
				'location' => 'order',
			)
		);
		$this->register(
			array(
				'id'       => 'perfcf-test/fact4-a',
				'label'    => 'A',
				'location' => 'order',
			)
		);

		$keys = array_keys( Package::container()->get( CheckoutFields::class )->get_fields_for_location( 'order' ) );
		$this->assertSame( array( 'perfcf-test/fact4-b', 'perfcf-test/fact4-a' ), array_values( array_intersect( $keys, array( 'perfcf-test/fact4-b', 'perfcf-test/fact4-a' ) ) ) );
	}

	/**
	 * Fact 9: a select field needs an options array of value and label pairs; without it registration is refused.
	 */
	public function test_select_without_options_is_refused(): void {
		$this->setExpectedIncorrectUsage( 'woocommerce_register_additional_checkout_field' );
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => 'perfcf-test/no-options',
				'label'    => 'No options',
				'location' => 'order',
				'type'     => 'select',
			)
		);

		$this->assertSame( '', Package::container()->get( CheckoutFields::class )->get_field_location( 'perfcf-test/no-options' ) );
	}

	/**
	 * Fact 5: each of the three options, filtered to hidden, changes what the block checkout reads, and the stored row is unchanged.
	 */
	public function test_filtering_the_three_options_to_hidden_changes_the_block_checkout_only(): void {
		$readers = array(
			'woocommerce_checkout_phone_field'     => array( CartCheckoutUtils::class, 'get_phone_field_visibility' ),
			'woocommerce_checkout_company_field'   => array( CartCheckoutUtils::class, 'get_company_field_visibility' ),
			'woocommerce_checkout_address_2_field' => array( CartCheckoutUtils::class, 'get_address_2_field_visibility' ),
		);

		foreach ( $readers as $option => $reader ) {
			// A stored row: option_<name> applies. No row: get_option() only applies default_option_<name>.
			$this->assert_hidden_without_write( $option, $reader, 'option_' );
			$this->assert_hidden_without_write( $option, $reader, 'default_option_' );
		}
	}

	/**
	 * Attach a hidden value through one of WordPress's read filters and check the reader sees it without a write.
	 *
	 * @param string   $option The option name.
	 * @param callable $reader The WooCommerce getter that reads it.
	 * @param string   $filter 'option_' when a row is stored, 'default_option_' when it is absent.
	 */
	private function assert_hidden_without_write( string $option, callable $reader, string $filter ): void {
		$writes = 0;
		$count  = static function ( $value ) use ( &$writes ) {
			++$writes;
			return $value;
		};
		$hide   = static function () {
			return 'hidden';
		};

		if ( 'option_' === $filter ) {
			update_option( $option, 'required' );
		} else {
			delete_option( $option );
		}
		add_filter( "pre_update_option_{$option}", $count );
		add_filter( "pre_add_option_{$option}", $count );
		add_filter( $filter . $option, $hide );

		$this->assertSame( 'hidden', call_user_func( $reader ), "{$option} via {$filter}" );

		remove_filter( $filter . $option, $hide );
		remove_filter( "pre_update_option_{$option}", $count );
		remove_filter( "pre_add_option_{$option}", $count );
		$this->assertSame( 0, $writes, "{$option} must not be written via {$filter}" );
	}

	/**
	 * Fact 6: the classic checkout reads all three options, through WC_Countries::get_default_address_fields() and get_address_fields().
	 */
	public function test_classic_checkout_hides_the_three_fields_when_the_options_are_hidden(): void {
		$keys = array(
			'woocommerce_checkout_phone_field'     => 'billing_phone',
			'woocommerce_checkout_company_field'   => 'billing_company',
			'woocommerce_checkout_address_2_field' => 'billing_address_2',
		);

		foreach ( $keys as $option => $key ) {
			delete_option( $option );
			$filter = static function () {
				return 'hidden';
			};
			add_filter( "default_option_{$option}", $filter );
			$fields = WC()->countries->get_address_fields( '', 'billing_' );
			remove_filter( "default_option_{$option}", $filter );

			$this->assertArrayNotHasKey( $key, $fields, "classic checkout must hide {$key} when {$option} is hidden" );
		}
	}

	/**
	 * Fact 7: a value persisted through WooCommerce's storage service is saved under the group's meta key and read back by its helper.
	 */
	public function test_order_values_are_stored_under_the_group_meta_key(): void {
		// The storage is a trait on the CheckoutFields service.
		$storage = Package::container()->get( CheckoutFields::class );
		$order   = wc_create_order();

		$storage->persist_field_for_order( 'perfcf-test/gift', 'yes', $order, 'other', false );
		$storage->persist_field_for_order( 'perfcf-test/billing-note', 'b', $order, 'billing', false );
		$storage->persist_field_for_order( 'perfcf-test/shipping-note', 's', $order, 'shipping', false );
		$order->save();

		$this->assertSame( 'yes', $order->get_meta( '_wc_other/perfcf-test/gift', true ) );
		$this->assertSame( 'b', $order->get_meta( '_wc_billing/perfcf-test/billing-note', true ) );
		$this->assertSame( 's', $order->get_meta( '_wc_shipping/perfcf-test/shipping-note', true ) );
		$this->assertSame( 'yes', $storage->get_field_from_object( 'perfcf-test/gift', $order, 'other' ) );
	}

	/**
	 * Item 8: a registered field accepts JSON Schema rules in `required` and `hidden`, and WooCommerce then counts it as conditional.
	 */
	public function test_required_and_hidden_accept_rules_and_mark_the_field_conditional(): void {
		$rule = array(
			'type'       => 'object',
			'properties' => array(
				'cart' => array(
					'properties' => array(
						'needs_shipping' => array( 'const' => true ),
					),
				),
			),
		);
		$this->register(
			array(
				'id'       => 'perfcf-test/conditional',
				'label'    => 'Conditional',
				'location' => 'order',
				'required' => $rule,
				'hidden'   => $rule,
			)
		);
		$this->register(
			array(
				'id'       => 'perfcf-test/plain',
				'label'    => 'Plain',
				'location' => 'order',
			)
		);

		$fields = Package::container()->get( CheckoutFields::class );
		$this->assertSame( 'order', $fields->get_field_location( 'perfcf-test/conditional' ) );
		$this->assertTrue( $fields->is_conditional_field( 'perfcf-test/conditional' ) );
		$this->assertFalse( $fields->is_conditional_field( 'perfcf-test/plain' ) );
	}

	/**
	 * Build the checkout document through WooCommerce's own request mapping.
	 *
	 * Calls CheckoutTrait::get_document_object_from_rest_request() (src/StoreApi/Utilities/CheckoutTrait.php, line 492 in
	 * WooCommerce 11.4.2) on the Store API checkout route, with a POST /wc/store/v1/checkout request. That mapping splits the
	 * additional_fields by key: contact keys go under customer.additional_fields, order keys under checkout.additional_fields.
	 * Address values are the billing and shipping address. The cart part is read from WC()->cart by DocumentObject::get_cart_data()
	 * (src/Blocks/Domain/Services/CheckoutFieldsSchema/DocumentObject.php).
	 *
	 * @param array $contact Contact values.
	 * @param array $address Address values, used for both addresses.
	 * @param array $order   Order values.
	 * @return array The document.
	 */
	private function document( array $contact = array(), array $address = array(), array $order = array() ): array {
		$route      = ( new ReflectionClass( Checkout::class ) )->newInstanceWithoutConstructor();
		$controller = perfcf_accessible( new ReflectionProperty( Checkout::class, 'additional_fields_controller' ) );
		$controller->setValue( $route, Package::container()->get( CheckoutFields::class ) );

		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_param( 'billing_address', $address );
		$request->set_param( 'shipping_address', $address );
		$request->set_param( 'additional_fields', $contact + $order );

		$mapping  = perfcf_accessible( new ReflectionMethod( Checkout::class, 'get_document_object_from_rest_request' ) );
		$document = $mapping->invoke( $route, $request );
		return json_decode( wp_json_encode( $document->get_data() ), true );
	}

	/**
	 * Item 8, step 1: where an added field's value sits in the document, one path per location.
	 *
	 * Pinned: contact customer.additional_fields["id"]; order checkout.additional_fields["id"]; address
	 * customer.billing_address["id"] and customer.shipping_address["id"]. An address field is not in customer.additional_fields or checkout.additional_fields.
	 */
	public function test_document_holds_added_field_values_at_pinned_paths(): void {
		foreach ( array( 'contact', 'address', 'order' ) as $location ) {
			$this->register(
				array(
					'id'       => 'perfcf-test/' . $location . '-value',
					'label'    => $location,
					'location' => $location,
					'type'     => 'text',
				)
			);
		}
		$doc = $this->document(
			array( 'perfcf-test/contact-value' => 'c' ),
			array( 'perfcf-test/address-value' => 'a' ),
			array( 'perfcf-test/order-value' => 'o' )
		);

		$this->assertSame( 'c', $this->at_path( $doc, Register::DOCUMENT_PATHS['value_contact'] )['perfcf-test/contact-value'] );
		$this->assertSame( 'a', $this->at_path( $doc, Register::DOCUMENT_PATHS['value_address'] )['perfcf-test/address-value'] );
		$this->assertSame( 'a', $doc['customer']['shipping_address']['perfcf-test/address-value'] );
		$this->assertSame( 'o', $this->at_path( $doc, Register::DOCUMENT_PATHS['value_order'] )['perfcf-test/order-value'] );
		$this->assertArrayNotHasKey( 'perfcf-test/address-value', $doc['customer']['additional_fields'] );
		$this->assertArrayNotHasKey( 'perfcf-test/address-value', $doc['checkout']['additional_fields'] );
	}

	/**
	 * The value in a document at a path.
	 *
	 * @param array    $doc  The document.
	 * @param string[] $path Keys from the root.
	 * @return mixed
	 */
	private function at_path( array $doc, array $path ) {
		foreach ( $path as $key ) {
			$doc = $doc[ $key ];
		}
		return $doc;
	}

	/**
	 * Item 8, step 1: cart item product ids sit in cart.items, one entry per unit; a variation appears as its own id and its parent id is absent.
	 *
	 * Source: DocumentObject::get_cart_data() maps each Store API cart item to $item['id'], the product's own id.
	 */
	public function test_document_lists_cart_product_ids_in_cart_items(): void {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();

		$simple = new WC_Product_Simple();
		$simple->set_name( 'Contract simple' );
		$simple->set_regular_price( '5' );
		$simple_id    = $simple->save();
		$ids          = $this->variable_product();
		$parent_id    = $ids[0];
		$variation_id = $ids[1];

		WC()->cart->add_to_cart( $simple_id, 2 );
		WC()->cart->add_to_cart( $parent_id, 1, $variation_id, array( 'attribute_size' => 'S' ) );
		$doc = $this->document();
		WC()->cart->empty_cart();

		$items = $this->at_path( $doc, Register::DOCUMENT_PATHS['product_ids'] );
		$this->assertSame( array( $simple_id, $simple_id, $variation_id ), $items );
		$this->assertNotContains( $parent_id, $items );
	}

	/**
	 * Item 8, step 1: the document has no category ids, so a category rule has no key to read. Not pinned.
	 *
	 * The cart part of the document is a fixed list of keys (DocumentObject::get_cart_data()); none carries categories.
	 * If WooCommerce adds one, this fails and the path goes into SPEC §15 item 8.
	 */
	public function test_document_has_no_category_ids(): void {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
		$parent = wp_insert_term( 'Contract Gifts', 'product_cat' );
		$child  = wp_insert_term( 'Contract Christmas', 'product_cat', array( 'parent' => $parent['term_id'] ) );
		$simple = new WC_Product_Simple();
		$simple->set_name( 'Contract categorised' );
		$simple->set_regular_price( '5' );
		$simple->set_category_ids( array( $child['term_id'] ) );
		WC()->cart->add_to_cart( $simple->save(), 1 );
		$doc = $this->document();
		WC()->cart->empty_cart();

		$this->assertSame(
			array( 'coupons', 'extensions', 'items', 'items_count', 'items_type', 'items_weight', 'needs_shipping', 'prefers_collection', 'shipping_rates', 'totals' ),
			$this->sorted_keys( $doc['cart'] )
		);
		$this->assertStringNotContainsString( 'categor', wp_json_encode( array_keys( $doc ) ) );
		$this->assertNotContains( $child['term_id'], $doc['cart']['items'] );
		$this->assertArrayNotHasKey( 'category_ids', Register::DOCUMENT_PATHS );
	}

	/**
	 * Sorted keys of an array.
	 *
	 * @param array $data The array.
	 * @return string[]
	 */
	private function sorted_keys( array $data ): array {
		$keys = array_keys( $data );
		sort( $keys );
		return $keys;
	}

	/**
	 * Create a variable product with one variation.
	 *
	 * @return int[] Parent id and variation id.
	 */
	private function variable_product(): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Contract variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent_id = $parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( '10' );
		$variation->set_status( 'publish' );
		$variation_id = $variation->save();
		WC_Product_Variable::sync( $parent_id );
		return array( $parent_id, $variation_id );
	}
}
