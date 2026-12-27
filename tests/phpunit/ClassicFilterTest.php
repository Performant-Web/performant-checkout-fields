<?php
/**
 * Tests for the classic checkout filter.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Classic\Filter;
use Performant\CheckoutFields\Fields\Definition;
use Performant\CheckoutFields\Fields\Store;
use WP_UnitTestCase;

/**
 * Covers Classic\Filter and Classic\AddedFields through WC()->checkout()->get_checkout_fields().
 */
class ClassicFilterTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		delete_option( Store::OPTION );
		// So the three option-driven fields are present before our settings apply.
		update_option( 'woocommerce_checkout_company_field', 'optional' );
		update_option( 'woocommerce_checkout_phone_field', 'optional' );
		update_option( 'woocommerce_checkout_address_2_field', 'optional' );
		Store::flush();
	}

	public function tear_down() {
		if ( function_exists( 'WC' ) && null !== WC()->cart ) {
			WC()->cart->empty_cart();
		}
		delete_option( Store::OPTION );
		Store::flush();
		$this->forget_wc_caches();
		parent::tear_down();
	}

	private function forget_wc_caches() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		foreach ( array( array( WC()->checkout(), 'fields' ), array( WC()->countries, 'locale' ), array( WC()->countries, 'default_address_fields' ) ) as $pair ) {
			if ( property_exists( $pair[0], $pair[1] ) ) {
				$property = new \ReflectionProperty( $pair[0], $pair[1] );
				$property->setAccessible( true );
				$property->setValue( $pair[0], 'fields' === $pair[1] ? null : array() );
			}
		}
	}

	private function fields() {
		$this->forget_wc_caches();
		return WC()->checkout()->get_checkout_fields();
	}

	private function store( array $data ) {
		update_option( Store::OPTION, $data, true );
		Store::flush();
	}

	private function added( $key, $location, $type = 'text', array $extra = array() ) {
		return array_merge(
			array(
				'key'         => $key,
				'type'        => $type,
				'label'       => ucfirst( str_replace( '_', ' ', $key ) ),
				'location'    => $location,
				'required'    => false,
				'placeholder' => '',
				'options'     => array(),
			),
			$extra
		);
	}

	private function core( $state ) {
		return array(
			'state'       => $state,
			'label'       => '',
			'placeholder' => '',
		);
	}

	public function test_no_option_leaves_the_fields_unchanged() {
		$with = $this->fields();
		Filter::unregister();
		$without = $this->fields();
		Filter::register();

		$this->assertSame( $without, $with );
	}

	public function test_the_filter_runs_at_priority_1000() {
		$this->assertSame( 1000, has_filter( 'woocommerce_checkout_fields', array( Filter::class, 'checkout_fields' ) ) );
	}

	public function test_a_required_order_field_follows_the_order_notes() {
		$po = array(
			'label'    => 'PO number',
			'required' => true,
		);
		$this->store( array( 'fields' => array( $this->added( 'po_number', 'order', 'text', $po ) ) ) );

		$order = $this->fields()['order'];
		$keys  = array_keys( $order );

		$this->assertArrayHasKey( 'perfcf_po_number', $order );
		$this->assertSame( 'PO number', $order['perfcf_po_number']['label'] );
		$this->assertTrue( $order['perfcf_po_number']['required'] );
		$this->assertGreaterThan( array_search( 'order_comments', $keys, true ), array_search( 'perfcf_po_number', $keys, true ) );
	}

	public function test_contact_follows_the_email_and_address_is_in_both_sections() {
		$this->store(
			array(
				'fields' => array(
					$this->added( 'tax_id', 'contact' ),
					$this->added( 'gate_code', 'address' ),
				),
			)
		);

		$fields  = $this->fields();
		$billing = array_keys( $fields['billing'] );

		$this->assertSame( array_search( 'billing_email', $billing, true ) + 1, array_search( 'perfcf_tax_id', $billing, true ) );
		$this->assertArrayHasKey( 'perfcf_gate_code', $fields['billing'] );
		$this->assertArrayHasKey( 'perfcf_shipping_gate_code', $fields['shipping'] );
		$this->assertSame( 'perfcf_gate_code', end( $billing ) );
	}

	public function test_a_select_starts_empty_with_options_keyed_by_text() {
		$this->store( array( 'fields' => array( $this->added( 'heard', 'order', 'select', array( 'options' => array( 'Radio', 'A friend' ) ) ) ) ) );

		$field = $this->fields()['order']['perfcf_heard'];

		$this->assertSame( 'select', $field['type'] );
		$this->assertSame(
			array(
				''         => 'Choose an option',
				'Radio'    => 'Radio',
				'A friend' => 'A friend',
			),
			$field['options']
		);
	}

	public function test_a_radio_has_its_options_keyed_by_text_and_no_empty_option() {
		$this->store( array( 'fields' => array( $this->added( 'contact_by', 'order', 'radio', array( 'options' => array( 'Email', 'Phone' ) ) ) ) ) );

		$field = $this->fields()['order']['perfcf_contact_by'];

		$this->assertSame( 'radio', $field['type'] );
		$this->assertSame(
			array(
				'Email' => 'Email',
				'Phone' => 'Phone',
			),
			$field['options']
		);
	}

	public function test_a_radio_option_with_html_is_passed_as_its_plain_text() {
		$definition = Definition::validate(
			array(
				'type'     => 'radio',
				'location' => 'order',
				'label'    => 'Contact by',
				'options'  => "<b>x</b>\nPhone",
			),
			array(),
			array()
		);
		$this->assertIsArray( $definition );
		$this->store( array( 'fields' => array( $definition ) ) );

		$stored = Store::fields();
		$field  = $this->fields()['order']['perfcf_contact_by'];

		$this->assertSame( array( 'x', 'Phone' ), $stored[0]['options'] );
		$this->assertSame(
			array(
				'x'     => 'x',
				'Phone' => 'Phone',
			),
			$field['options']
		);
	}

	public function test_a_radio_has_no_placeholder_even_when_one_is_stored() {
		$this->store(
			array(
				'fields' => array(
					$this->added(
						'contact_by',
						'order',
						'radio',
						array(
							'options'     => array( 'Email', 'Phone' ),
							'placeholder' => 'Pick one',
						)
					),
				),
			)
		);

		$field = $this->fields()['order']['perfcf_contact_by'];

		$this->assertArrayNotHasKey( 'placeholder', $field );
	}

	public function test_a_textarea_keeps_its_placeholder() {
		$this->store( array( 'fields' => array( $this->added( 'delivery_note', 'order', 'textarea', array( 'placeholder' => 'Gate code or safe place' ) ) ) ) );

		$field = $this->fields()['order']['perfcf_delivery_note'];

		$this->assertSame( 'textarea', $field['type'] );
		$this->assertSame( 'Gate code or safe place', $field['placeholder'] );
	}

	public function test_hidden_company_is_removed_and_required_phone_is_required() {
		$this->store(
			array(
				'core' => array(
					'company' => $this->core( 'hidden' ),
					'phone'   => $this->core( 'required' ),
				),
			)
		);

		$fields = $this->fields();

		$this->assertArrayNotHasKey( 'billing_company', $fields['billing'] );
		$this->assertArrayNotHasKey( 'shipping_company', $fields['shipping'] );
		$this->assertTrue( $fields['billing']['billing_phone']['required'] );
	}

	public function test_a_protected_field_stored_hidden_stays_required() {
		$this->store( array( 'core' => array( 'country' => $this->core( 'hidden' ) ) ) );

		$billing = $this->fields()['billing'];

		$this->assertArrayHasKey( 'billing_country', $billing );
		$this->assertTrue( $billing['billing_country']['required'] );
	}

	public function test_a_section_order_sets_priorities_and_unlisted_fields_follow() {
		$this->store( array( 'order' => array( 'billing' => array( 'billing_email', 'billing_first_name', 'billing_last_name' ) ) ) );

		$billing = $this->fields()['billing'];

		$this->assertSame( 10, $billing['billing_email']['priority'] );
		$this->assertSame( 20, $billing['billing_first_name']['priority'] );
		$this->assertSame( 30, $billing['billing_last_name']['priority'] );
		$this->assertGreaterThan( 30, $billing['billing_country']['priority'] );
		$this->assertSame( array( 'billing_email', 'billing_first_name', 'billing_last_name' ), array_slice( array_keys( $billing ), 0, 3 ) );
	}

	public function test_a_required_address_2_is_required_in_the_address_script_data() {
		$this->store( array( 'core' => array( 'address_2' => $this->core( 'required' ) ) ) );
		$this->forget_wc_caches();

		$defaults = WC()->countries->get_default_address_fields();
		$locale   = apply_filters( 'woocommerce_get_country_locale', array( 'XX' => array( 'address_2' => array( 'required' => false ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook, under test.

		$this->assertTrue( $defaults['address_2']['required'] );
		$this->assertTrue( $locale['XX']['address_2']['required'] );
		$this->assertTrue( $this->fields()['billing']['billing_address_2']['required'] );
	}

	public function test_a_country_that_hides_a_field_never_gets_it_required() {
		$this->store( array( 'core' => array( 'address_2' => $this->core( 'required' ) ) ) );

		$locale = apply_filters(
			'woocommerce_get_country_locale', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook, under test.
			array(
				'XX' => array(
					'address_2' => array(
						'required' => false,
						'hidden'   => true,
					),
				),
			)
		);

		$this->assertFalse( $locale['XX']['address_2']['required'] );
	}

	/**
	 * Our tab's state wins over WooCommerce's own option, on load and in the address script data.
	 *
	 * @dataProvider optional_and_required_names
	 *
	 * @param string $name  Core field name.
	 * @param string $state Stored state.
	 * @param bool   $want  Expected `required`.
	 */
	public function test_core_state_wins_over_the_woocommerce_default( $name, $state, $want ) {
		$this->store( array( 'core' => array( $name => $this->core( $state ) ) ) );
		// WooCommerce's own setting says the opposite of our tab; ours must win.
		update_option( 'woocommerce_checkout_' . $name . '_field', $want ? 'optional' : 'required' );
		$this->forget_wc_caches();

		$billing = $this->fields()['billing'][ 'billing_' . $name ];
		$this->assertSame( $want, $billing['required'] );
		$this->assertSame( $want, WC()->countries->get_address_fields( 'US', 'billing_' )[ 'billing_' . $name ]['required'] );

		// WooCommerce has no phone entry in the country locale or the default address fields.
		if ( 'phone' === $name ) {
			return;
		}
		$defaults = WC()->countries->get_default_address_fields();
		$locale   = apply_filters( 'woocommerce_get_country_locale', array( 'XX' => array( $name => array( 'required' => ! $want ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook, under test.
		$this->assertSame( $want, $defaults[ $name ]['required'] );
		$this->assertSame( $want, $locale['XX'][ $name ]['required'] );
	}

	/**
	 * Cases for the test above.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function optional_and_required_names() {
		$cases = array();
		foreach ( array( 'phone', 'company', 'address_2' ) as $name ) {
			$cases[ $name . ' required' ] = array( $name, 'required', true );
			$cases[ $name . ' optional' ] = array( $name, 'optional', false );
		}
		return $cases;
	}

	public function test_reading_the_fields_adds_no_queries() {
		global $wpdb;
		$this->store(
			array(
				'fields' => array( $this->added( 'po_number', 'order' ) ),
				'core'   => array( 'company' => $this->core( 'hidden' ) ),
			)
		);
		$this->fields();

		Filter::unregister();
		$before = $wpdb->num_queries;
		$this->fields();
		$without = $wpdb->num_queries - $before;
		Filter::register();

		Store::flush();
		$before = $wpdb->num_queries;
		$this->fields();
		$with = $wpdb->num_queries - $before;

		$this->assertSame( $without, $with );
	}

	public function test_a_category_rule_field_is_present_only_when_the_cart_holds_a_product_in_the_category() {
		$gifts = $this->category( 'Gifts' );
		$this->store( array( 'fields' => array( $this->added( 'gift_message', 'order', 'text', array( 'cart' => $this->rule( array(), array( $gifts ) ) ) ) ) ) );

		$this->assertArrayNotHasKey( 'perfcf_gift_message', $this->fields()['order'], 'Empty cart.' );

		$this->cart_add( $this->product( array() ) );
		$this->assertArrayNotHasKey( 'perfcf_gift_message', $this->fields()['order'], 'A product in no category.' );

		$this->cart_add( $this->product( array( $gifts ) ) );
		$this->assertArrayHasKey( 'perfcf_gift_message', $this->fields()['order'], 'The cart changed: read again.' );

		WC()->cart->empty_cart();
		$this->assertArrayNotHasKey( 'perfcf_gift_message', $this->fields()['order'], 'Emptied again.' );
	}

	public function test_a_variation_counts_as_its_parent_product() {
		$gifts = $this->category( 'Gifts' );
		$this->store( array( 'fields' => array( $this->added( 'gift_message', 'order', 'text', array( 'cart' => $this->rule( array(), array( $gifts ) ) ) ) ) ) );

		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Gift shirt' );
		$parent->set_attributes( array( $attribute ) );
		$parent->set_category_ids( array( $gifts ) );
		$parent_id = $parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( '10' );
		$variation->set_status( 'publish' );
		$variation_id = $variation->save();
		\WC_Product_Variable::sync( $parent_id );
		$this->assertNotFalse( WC()->cart->add_to_cart( $parent_id, 1, $variation_id, array( 'attribute_size' => 'S' ) ) );

		$this->assertArrayHasKey( 'perfcf_gift_message', $this->fields()['order'] );
	}

	public function test_a_product_rule_leaves_protected_fields_and_condition_only_fields_alone() {
		$this->store(
			array(
				'fields' => array(
					$this->added( 'unit_code', 'address', 'text', array( 'cart' => $this->rule( array( 999999 ), array() ) ) ),
					$this->added( 'customer_type', 'order' ),
					$this->added(
						'tax_id',
						'order',
						'text',
						array(
							'condition' => array(
								'field' => 'customer_type',
								'test'  => 'is',
								'value' => 'Business',
							),
						)
					),
				),
			)
		);
		$this->cart_add( $this->product( array() ) );

		$fields = $this->fields();

		$this->assertArrayNotHasKey( 'perfcf_unit_code', $fields['billing'] );
		$this->assertArrayNotHasKey( 'perfcf_shipping_unit_code', $fields['shipping'] );
		$this->assertTrue( $fields['billing']['billing_email']['required'] );
		$this->assertTrue( $fields['billing']['billing_country']['required'] );
		$this->assertArrayHasKey( 'perfcf_tax_id', $fields['order'] );
	}

	/**
	 * SPEC §10: reading the cart for a category rule costs at most 10 queries for 10 products; nothing else costs any.
	 *
	 * @dataProvider budget_rules
	 *
	 * @param string $kind  `categories`, `products` or `none`.
	 * @param int    $bound The most queries the filter may add.
	 */
	public function test_cart_rule_query_budget( $kind, $bound ) {
		global $wpdb;
		$gifts = $this->category( 'Gifts' );
		$ids   = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$ids[] = $this->product( array( $gifts ) );
			$this->cart_add( end( $ids ) );
		}
		$extra = array();
		if ( 'categories' === $kind ) {
			$extra['cart'] = $this->rule( array(), array( $gifts ) );
		} elseif ( 'products' === $kind ) {
			$extra['cart'] = $this->rule( array( $ids[0] ), array() );
		}
		$this->store( array( 'fields' => array( $this->added( 'gift_message', 'order', 'text', $extra ) ) ) );
		Store::fields(); // The option is read once per request whatever the rules; keep it out of the count.
		WC()->cart->get_cart();
		$empty = array(
			'billing'  => array(),
			'shipping' => array(),
			'order'    => array(),
		);

		wp_cache_flush();
		$before = $wpdb->num_queries;
		$out    = Filter::checkout_fields( $empty );
		$added  = $wpdb->num_queries - $before;

		$this->assertArrayHasKey( 'perfcf_gift_message', $out['order'] );
		$this->assertLessThanOrEqual( $bound, $added );
	}

	public static function budget_rules() {
		return array(
			'category rule' => array( 'categories', 10 ),
			'product rule'  => array( 'products', 0 ),
			'no rule'       => array( 'none', 0 ),
		);
	}

	private function rule( array $products, array $categories ) {
		return array(
			'products'   => $products,
			'categories' => $categories,
		);
	}

	private function category( $name ) {
		return (int) self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => $name,
			)
		);
	}

	private function product( array $categories ) {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Rule product' );
		$product->set_regular_price( '5' );
		$product->set_category_ids( $categories );
		return $product->save();
	}

	private function cart_add( $product_id ) {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		$this->assertNotFalse( WC()->cart->add_to_cart( $product_id ) );
	}
}
