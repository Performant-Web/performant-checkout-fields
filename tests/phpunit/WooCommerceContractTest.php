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
}
