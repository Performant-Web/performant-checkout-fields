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
use Performant\CheckoutFields\Classic\Save;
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

	public function test_a_rule_that_cannot_be_enforced_registers_as_optional_without_hidden() {
		$category = $this->field( 'nick', 'order', 'text', array( 'required' => true ) + $this->cart( array(), array( 7 ) ) );
		$this->store( array( $category ) );

		$args = $this->registered_args_for( 'nick' );

		$this->assertFalse( $args['required'] );
		$this->assertArrayNotHasKey( 'hidden', $args );
		$this->assertNull( Register::rules_for( $category, array( $category ), array() ) );
		$this->assertFalse( Register::enforced( $category, array( $category ) ) );
	}

	public function test_a_cart_rule_naming_a_variable_product_is_not_enforced() {
		$simple   = $this->field( 'po_number', 'order', 'text', array( 'required' => true ) + $this->cart( array( 3 ), array() ) );
		$variable = $this->field( 'gift_note', 'order', 'text', array( 'required' => true ) + $this->cart( array( 3, 4 ), array() ) );
		$alone    = $this->field( 'engraving', 'order', 'text', array( 'required' => true ) + $this->cart( array( 4 ), array() ) );

		$variable['cart']['variable'] = array( 4 );
		$alone['cart']['variable']    = array( 4 );
		$fields                       = array( $simple, $variable, $alone );
		$this->store( $fields );

		$registered = array();
		add_filter(
			'perfcf_field_args',
			static function ( $args ) use ( &$registered ) {
				$registered[ $args['id'] ] = $args;
				return $args;
			}
		);
		Register::register_fields();

		$this->assertTrue( Register::enforced( $simple, $fields ) );
		$this->assertArrayHasKey( 'hidden', $registered['perfcf/po_number'] );
		$named = array(
			'gift_note' => $variable,
			'engraving' => $alone,
		);
		foreach ( $named as $key => $field ) {
			$this->assertFalse( Register::enforced( $field, $fields ), $key );
			$this->assertFalse( $registered[ 'perfcf/' . $key ]['required'], $key );
			$this->assertArrayNotHasKey( 'hidden', $registered[ 'perfcf/' . $key ], $key );
		}
	}

	public function test_enforced_says_whether_the_whole_rule_can_be_written() {
		$source = $this->field( 'size', 'contact' );
		$field  = $this->field( 'po_number', 'order', 'text', $this->cond( 'any' ) );
		$plain  = $this->field( 'nick', 'order' );

		$this->assertTrue( Register::enforced( $field, array( $source, $field ) ) );
		$this->assertFalse( Register::enforced( $plain, array( $source, $plain ) ) );
	}

	public function test_a_field_without_a_rule_is_unchanged_and_a_dead_condition_is_no_rule() {
		$plain = $this->registered_args( $this->field( 'size', 'order', 'text', array( 'required' => true ) ) );
		$dead  = $this->registered_args( $this->field( 'po_number', 'order', 'text', array( 'required' => true ) + $this->cond( 'any', '', 'gone' ) ) );

		$this->assertTrue( $plain['required'] );
		$this->assertTrue( $dead['required'] );
		$this->assertArrayNotHasKey( 'hidden', $dead );
	}

	public function test_an_optional_field_with_an_enforced_rule_has_hidden_and_no_required() {
		$source = $this->field( 'size', 'contact' );
		$field  = $this->field( 'po_number', 'order', 'text', $this->cond( 'checked' ) );
		$this->store( array( $source, $field ) );

		$args = $this->registered_args_for( 'po_number' );

		$this->assertArrayHasKey( 'hidden', $args );
		$this->assertArrayNotHasKey( 'required', $args );
	}

	public function test_a_required_field_with_an_enforced_rule_gets_the_rule_as_required() {
		$source = $this->field( 'size', 'contact' );
		$field  = $this->field( 'po_number', 'order', 'text', array( 'required' => true ) + $this->cond( 'any' ) );
		$this->store( array( $source, $field ) );

		$args = $this->registered_args_for( 'po_number' );

		$this->assertSame( Register::rules_for( $field, array( $source, $field ), Register::DOCUMENT_PATHS )['required'], $args['required'] );
		$this->assertSame( array_merge( array( 'type' => 'object' ), $args['hidden']['not'] ), $args['required'] );
	}

	/**
	 * A rule maps to the hidden and required schemas, or to nothing when a path is missing.
	 *
	 * @dataProvider rule_rows
	 *
	 * @param array      $extra         Rule keys of the field.
	 * @param array      $paths         Document paths.
	 * @param array|null $expected_rule Expected rule schema.
	 */
	public function test_rules_map_to_hidden_and_required( $extra, $paths, $expected_rule ) {
		$source = $this->field( 'size', 'contact' );
		$field  = $this->field( 'po_number', 'order', 'text', array( 'required' => true ) + $extra );

		$rules = Register::rules_for( $field, array( $source, $field ), $paths );

		if ( null === $expected_rule ) {
			$this->assertNull( $rules );
			return;
		}
		$this->assertSame( array_merge( array( 'type' => 'object' ), $expected_rule ), $rules['required'] );
		$this->assertSame(
			array(
				'type' => 'object',
				'not'  => $expected_rule,
			),
			$rules['hidden']
		);
	}

	public function rule_rows() {
		$paths = Register::DOCUMENT_PATHS;
		$all   = $paths + array( 'category_ids' => array( 'cart', 'category_ids' ) );
		$cats  = $this->cart_schema( 'category_ids', array( 9 ) );
		$prods = $this->cart_schema( 'items', array( 3 ) );

		return array(
			'is'                    => array( $this->cond( 'is', 'L' ), $paths, $this->value_schema( array( 'const' => 'L' ), true ) ),
			'is_not'                => array( $this->cond( 'is_not', 'L' ), $paths, $this->value_schema( array( 'not' => array( 'const' => 'L' ) ), false ) ),
			'any'                   => array( $this->cond( 'any' ), $paths, $this->value_schema( array( 'minLength' => 1 ), true ) ),
			'empty'                 => array( $this->cond( 'empty' ), $paths, $this->value_schema( array( 'maxLength' => 0 ), false ) ),
			'checked'               => array( $this->cond( 'checked' ), $paths, $this->value_schema( array( 'const' => true ), true ) ),
			'not_checked'           => array( $this->cond( 'not_checked' ), $paths, $this->value_schema( array( 'not' => array( 'const' => true ) ), false ) ),
			'unpinned kind'         => array( $this->cond( 'any' ), array(), null ),
			'unknown test'          => array( $this->cond( 'weird' ), $paths, null ),
			'product rule'          => array( $this->cart( array( 3 ), array() ), $paths, $prods ),
			'category rule'         => array( $this->cart( array(), array( 9 ) ), $all, $cats ),
			'category not pinned'   => array( $this->cart( array(), array( 9 ) ), $paths, null ),
			'products or cats'      => array( $this->cart( array( 3 ), array( 9 ) ), $all, array( 'anyOf' => array( $prods, $cats ) ) ),
			'condition and product' => array(
				$this->cond( 'any' ) + $this->cart( array( 3 ), array() ),
				$paths,
				array( 'allOf' => array( $this->value_schema( array( 'minLength' => 1 ), true ), $prods ) ),
			),
		);
	}

	public function test_an_address_source_reads_the_billing_value() {
		$source = $this->field( 'size', 'address' );
		$field  = $this->field( 'po_number', 'order', 'text', $this->cond( 'any' ) );

		$rules = Register::rules_for( $field, array( $source, $field ), Register::DOCUMENT_PATHS );

		$this->assertArrayHasKey( 'billing_address', $rules['hidden']['not']['properties']['customer']['properties'] );
	}

	public function test_core_fields_are_untouched_by_an_enforced_field() {
		$source = $this->field( 'size', 'contact' );
		$field  = $this->field( 'po_number', 'order', 'text', $this->cond( 'any' ) );
		$this->store( array( $source, $field ) );
		update_option( 'woocommerce_checkout_phone_field', 'required' );

		Register::register_fields();

		$this->assertSame( 'required', get_option( 'woocommerce_checkout_phone_field' ) );
		$this->assertSame( 'required', Register::filter_option( 'required', 'woocommerce_checkout_phone_field' ) );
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

	public function test_a_value_for_a_field_its_condition_hides_is_dropped_from_the_order() {
		$this->store( array( $this->field( 'size', 'contact', 'text' ), $this->field( 'tax_id', 'order', 'text', $this->cond( 'is', 'Business' ) ) ) );

		$private  = $this->order_with( array( 'size' => 'Private' ) );
		$business = $this->order_with( array( 'size' => 'Business' ) );

		$this->assertSame( '', $private->get_meta( '_wc_other/perfcf/tax_id' ) );
		$this->assertArrayNotHasKey( 'tax_id', (array) $private->get_meta( '_perfcf_labels' ) );
		$this->assertSame( 'TAX-1', $business->get_meta( '_wc_other/perfcf/tax_id' ) );
		$this->assertArrayHasKey( 'tax_id', (array) $business->get_meta( '_perfcf_labels' ) );
	}

	public function test_a_value_is_dropped_when_the_cart_has_no_product_of_the_rule() {
		$product = new \WC_Product_Simple();
		$product->save();
		$this->store( array( $this->field( 'tax_id', 'order', 'text', $this->cart( array( $product->get_id() ), array() ) ) ) );

		$order = $this->order_with( array() );

		$this->assertSame( '', $order->get_meta( '_wc_other/perfcf/tax_id' ) );
	}

	public function test_a_value_is_kept_when_the_field_is_not_enforced() {
		// A category rule has no pinned document path, so it is not enforced: the field is shown and its value kept.
		$this->store( array( $this->field( 'tax_id', 'order', 'text', $this->cart( array(), array( 9 ) ) ) ) );

		$order = $this->order_with( array() );

		$this->assertSame( 'TAX-1', $order->get_meta( '_wc_other/perfcf/tax_id' ) );
	}

	public function test_a_value_is_kept_when_the_rule_names_a_variable_product() {
		$product = ( new \WC_Product_Variable() )->save();
		$field   = $this->field( 'tax_id', 'order', 'text', $this->cart( array( $product ), array() ) );

		$field['cart']['variable'] = array( $product );
		$this->store( array( $field ) );

		$order = $this->order_with( array() );

		$this->assertSame( 'TAX-1', $order->get_meta( '_wc_other/perfcf/tax_id' ) );
	}

	public function test_the_hook_runs_no_query_without_an_enforced_field() {
		global $wpdb;
		$this->store( array( $this->field( 'tax_id', 'order', 'text', $this->cart( array(), array( 9 ) ) ) ) );
		$order = new \WC_Order();
		$order->update_meta_data( '_wc_other/perfcf/tax_id', 'TAX-1' );

		$before = $wpdb->num_queries;
		Register::drop_hidden_values( $order, new WP_REST_Request( 'POST', '/wc/store/v1/checkout' ) );

		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_a_product_rule_reads_no_terms() {
		$product = new \WC_Product_Simple();
		$product->save();
		$this->store( array( $this->field( 'tax_id', 'order', 'text', $this->cart( array( $product->get_id() ), array() ) ) ) );
		$order = new \WC_Order();
		$order->update_meta_data( '_wc_other/perfcf/tax_id', 'TAX-1' );
		WC()->cart->empty_cart();

		// WordPress only keeps $wpdb->queries when SAVEQUERIES is set, which the PHPUnit bootstrap does not do.
		// The query filter sees every statement whatever the setting, so the log is collected here.
		$sql = array();
		$log = static function ( $query ) use ( &$sql ) {
			$sql[] = $query;
			return $query;
		};
		add_filter( 'query', $log );
		// The hook itself runs no SQL on this path, so a canary query proves the log is collecting at all.
		$GLOBALS['wpdb']->get_var( 'SELECT 1' );
		Register::drop_hidden_values( $order, new WP_REST_Request( 'POST', '/wc/store/v1/checkout' ) );
		remove_filter( 'query', $log );

		$this->assertSame( '', $order->get_meta( '_wc_other/perfcf/tax_id' ) );
		$this->assertNotEmpty( $sql, 'No query was recorded, so the check below would prove nothing.' );
		$this->assertSame( array(), array_values( array_filter( $sql, static fn( $q ) => false !== stripos( $q, 'term_' ) ) ) );
	}

	public function test_an_address_field_hidden_by_its_rule_loses_both_address_keys_and_its_label() {
		$this->store( array( $this->field( 'size', 'contact', 'text' ), $this->field( 'tax_id', 'address', 'text', $this->cond( 'is', 'Business' ) ) ) );
		wc_load_cart();
		$order = new \WC_Order();
		$order->update_meta_data( '_wc_billing/perfcf/tax_id', 'TAX-1' );
		$order->update_meta_data( '_wc_shipping/perfcf/tax_id', 'TAX-1' );
		$order->update_meta_data( '_wc_other/perfcf/size', 'Private' );
		$order->update_meta_data(
			Save::LABELS_META,
			array(
				'size'   => 'Size',
				'tax_id' => 'Tax id',
			)
		);

		do_action( 'woocommerce_store_api_checkout_update_order_from_request', $order, new WP_REST_Request( 'POST', '/wc/store/v1/checkout' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.

		$this->assertSame( '', $order->get_meta( '_wc_billing/perfcf/tax_id' ) );
		$this->assertSame( '', $order->get_meta( '_wc_shipping/perfcf/tax_id' ) );
		$this->assertSame( array( 'size' => 'Size' ), (array) $order->get_meta( '_perfcf_labels' ) );
	}

	/**
	 * Fires the order action with a real order that holds a Tax ID and the given other values.
	 *
	 * @param array<string, string> $values Values by field key, stored as WooCommerce stores contact fields.
	 */
	private function order_with( array $values ): \WC_Order {
		wc_load_cart();
		$order = new \WC_Order();
		$order->update_meta_data( '_wc_other/perfcf/tax_id', 'TAX-1' );
		$order->update_meta_data( Save::LABELS_META, array( 'tax_id' => 'Tax id' ) );
		foreach ( $values as $key => $value ) {
			$order->update_meta_data( '_wc_other/perfcf/' . $key, $value );
		}
		do_action( 'woocommerce_store_api_checkout_update_order_from_request', $order, new WP_REST_Request( 'POST', '/wc/store/v1/checkout' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		return $order;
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

	/**
	 * Registered args of one already-stored field.
	 *
	 * @param string $key Field key.
	 * @return array<string, mixed>
	 */
	private function registered_args_for( $key ) {
		$captured = null;
		add_filter(
			'perfcf_field_args',
			static function ( $args ) use ( &$captured, $key ) {
				if ( 'perfcf/' . $key === $args['id'] ) {
					$captured = $args;
				}
				return $args;
			}
		);
		Register::register_fields();
		return $captured;
	}

	private function cond( $test, $value = '', $source = 'size' ) {
		return array(
			'condition' => array(
				'field' => $source,
				'test'  => $test,
				'value' => $value,
			),
		);
	}

	private function cart( array $products, array $categories ) {
		return array(
			'cart' => array(
				'products'   => $products,
				'categories' => $categories,
			),
		);
	}

	private function value_schema( array $value, $present ) {
		$leaf = array( 'properties' => array( 'perfcf/size' => $value ) );
		if ( $present ) {
			$leaf['required'] = array( 'perfcf/size' );
		}
		return array( 'properties' => array( 'customer' => array( 'properties' => array( 'additional_fields' => $leaf ) ) ) );
	}

	private function cart_schema( $key, array $ids ) {
		return array(
			'properties' => array(
				'cart' => array(
					'properties' => array( $key => array( 'contains' => array( 'enum' => $ids ) ) ),
					'required'   => array( $key ),
				),
			),
			'required'   => array( 'cart' ),
		);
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
