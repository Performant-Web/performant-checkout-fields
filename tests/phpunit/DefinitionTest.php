<?php
/**
 * Tests for the field definition rules.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Definition;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Fields\Definition (SPEC §12, F1 and F5).
 */
class DefinitionTest extends WP_UnitTestCase {

	private function input( array $overrides = array() ) {
		return array_merge(
			array(
				'key'      => 'po_number',
				'type'     => 'text',
				'label'    => 'PO number',
				'location' => 'order',
				'required' => false,
			),
			$overrides
		);
	}

	private function stored( $key, $label = null ) {
		return array(
			'key'         => $key,
			'type'        => 'text',
			'label'       => null === $label ? $key : $label,
			'location'    => 'order',
			'required'    => false,
			'placeholder' => '',
			'options'     => array(),
		);
	}

	private function assert_error( $expected, $result ) {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( $expected, $result->get_error_message() );
	}

	public function test_each_type_and_location_is_accepted() {
		foreach ( array( 'text', 'select', 'checkbox', 'date', 'textarea', 'radio' ) as $type ) {
			foreach ( array( 'contact', 'address', 'order' ) as $location ) {
				$result = Definition::validate(
					$this->input(
						array(
							'type'     => $type,
							'location' => $location,
							'options'  => "One\nTwo",
						)
					),
					array(),
					array()
				);
				$this->assertIsArray( $result, "$type in $location" );
				$this->assertSame( $type, $result['type'] );
				$this->assertSame( $location, $result['location'] );
			}
		}
	}

	public function test_unknown_type_and_location_are_refused() {
		$this->assert_error( 'Choose a field type.', Definition::validate( $this->input( array( 'type' => 'number' ) ), array(), array() ) );
		$this->assert_error( 'Choose where the field goes.', Definition::validate( $this->input( array( 'location' => 'shipping' ) ), array(), array() ) );
	}

	public function test_result_has_the_stored_shape() {
		$result = Definition::validate(
			$this->input(
				array(
					'required'    => '1',
					'placeholder' => '<i>e.g. 123</i>',
					'options'     => array( 'ignored' ),
				)
			),
			array(),
			array()
		);
		$this->assertSame(
			array(
				'key'         => 'po_number',
				'type'        => 'text',
				'label'       => 'PO number',
				'location'    => 'order',
				'required'    => true,
				'placeholder' => 'e.g. 123',
				'options'     => array(),
			),
			$result
		);
	}

	public function test_html_label_is_stored_as_plain_text_of_100_characters() {
		$label  = '<b>' . str_repeat( 'abcdefghij', 20 ) . '</b>';
		$result = Definition::validate( $this->input( array( 'label' => $label ) ), array(), array() );
		$this->assertSame( str_repeat( 'abcdefghij', 10 ), $result['label'] );
		$this->assertSame( 100, mb_strlen( $result['label'] ) );
	}

	public function test_empty_label_is_refused() {
		$this->assert_error( 'Add a label.', Definition::validate( $this->input( array( 'label' => '<b></b>' ) ), array(), array() ) );
	}

	public function test_select_without_options_is_refused() {
		foreach ( array( '', "\n \n\n", array(), array( '', ' ' ) ) as $options ) {
			$result = Definition::validate(
				$this->input(
					array(
						'type'    => 'select',
						'options' => $options,
					)
				),
				array(),
				array()
			);
			$this->assert_error( 'Add at least one option', $result );
		}
	}

	public function test_select_options_are_cleaned_in_order() {
		$result = Definition::validate(
			$this->input(
				array(
					'type'        => 'select',
					'options'     => "<b>Net 30</b>\n\nNet 60\nNet 30\n",
					'placeholder' => 'dropped',
				)
			),
			array(),
			array()
		);
		$this->assertSame( array( 'Net 30', 'Net 60' ), $result['options'] );
		$this->assertSame( '', $result['placeholder'] );
	}

	public function test_31st_field_is_refused_and_editing_one_of_30_is_accepted() {
		$existing = array();
		for ( $i = 1; $i <= 30; $i++ ) {
			$existing[] = $this->stored( 'f' . $i );
		}
		$this->assert_error( 'You have 30 fields, the limit. Delete one to add another.', Definition::validate( $this->input(), $existing, array() ) );

		$edit = Definition::validate(
			$this->input(
				array(
					'key'          => 'f3',
					'original_key' => 'f3',
					'label'        => 'Renamed',
				)
			),
			$existing,
			array()
		);
		$this->assertIsArray( $edit );
		$this->assertSame( 'Renamed', $edit['label'] );
	}

	public function test_woocommerce_keys_are_refused() {
		foreach ( array( 'billing_company', 'company', 'order_notes', 'terms', 'account_x' ) as $key ) {
			$this->assert_error( "WooCommerce uses the key $key.", Definition::validate( $this->input( array( 'key' => $key ) ), array(), array() ) );
		}
	}

	public function test_deleted_key_is_refused() {
		$this->assert_error(
			"The key po_number belonged to a deleted field and can't be reused.",
			Definition::validate( $this->input(), array(), array( 'po_number' ) )
		);
	}

	public function test_key_used_by_another_field_is_refused() {
		$this->assert_error(
			'The key po_number is already used by the field Purchase order.',
			Definition::validate( $this->input(), array( $this->stored( 'po_number', 'Purchase order' ) ), array() )
		);
	}

	public function test_badly_formed_key_is_refused() {
		foreach ( array( 'PO', '1st', '_x', 'a-b', str_repeat( 'a', 41 ) ) as $key ) {
			$this->assert_error(
				'Use lower-case letters, numbers and underscores for the key, starting with a letter.',
				Definition::validate( $this->input( array( 'key' => $key ) ), array(), array() )
			);
		}
	}

	public function test_changed_key_on_edit_is_refused() {
		$this->assert_error(
			"A field's key can't be changed.",
			Definition::validate(
				$this->input(
					array(
						'key'          => 'po_ref',
						'original_key' => 'po_number',
					)
				),
				array( $this->stored( 'po_number' ) ),
				array()
			)
		);
	}

	public function test_key_from_another_plugin_is_refused() {
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$add = static function ( $fields ) {
			$fields['billing']['vat_id']      = array( 'label' => 'VAT ID' );
			$fields['billing']['perfcf_mine'] = array( 'label' => 'Ours' );
			return $fields;
		};
		add_filter( 'woocommerce_checkout_fields', $add );
		$this->reset_checkout_fields();

		$this->assert_error( 'Another plugin uses the key vat_id.', Definition::validate( $this->input( array( 'key' => 'vat_id' ) ), array(), array() ) );
		$this->assertIsArray( Definition::validate( $this->input( array( 'key' => 'perfcf_mine' ) ), array(), array() ) );

		remove_filter( 'woocommerce_checkout_fields', $add );
		$this->reset_checkout_fields();
	}

	public function test_key_is_made_from_the_label() {
		$input  = $this->input(
			array(
				'key'   => '',
				'label' => '  PO -- Number! ',
			)
		);
		$result = Definition::validate( $input, array(), array() );
		$this->assertSame( 'po_number', $result['key'] );
	}

	public function test_non_latin_labels_get_field_n() {
		foreach ( array( 'رقم الطلب', '注文番号' ) as $label ) {
			$input = $this->input(
				array(
					'key'   => '',
					'label' => $label,
				)
			);
			$this->assertSame( 'field_1', Definition::validate( $input, array(), array() )['key'] );
			$this->assertSame( 'field_2', Definition::validate( $input, array( $this->stored( 'field_1' ) ), array() )['key'] );
			$this->assertSame( 'field_3', Definition::validate( $input, array( $this->stored( 'field_1' ) ), array( 'field_2' ) )['key'] );
			$this->assertSame( $label, Definition::validate( $input, array(), array() )['label'] );
		}
	}

	public function test_required_empty_value_is_refused_with_the_label() {
		$field = Definition::validate( $this->input( array( 'required' => true ) ), array(), array() );
		$this->assert_error( 'PO number is a required field.', Definition::validate_value( $field, '' ) );
		$this->assert_error( 'PO number is a required field.', Definition::validate_value( $field, null ) );
		$this->assertSame( '', Definition::validate_value( $this->stored( 'po_number' ), '' ) );
	}

	public function test_text_value_is_sanitised_and_length_capped() {
		$field = $this->stored( 'po_number', 'PO number' );
		$this->assertSame( 'x', Definition::validate_value( $field, '<b>x</b>' ) );
		$this->assertSame( "O'Brien", Definition::validate_value( $field, "O\\'Brien" ) );
		$this->assertSame( str_repeat( 'é', 1000 ), Definition::validate_value( $field, str_repeat( 'é', 1000 ) ) );
		$this->assert_error( 'PO number is too long. Use 1,000 characters or fewer.', Definition::validate_value( $field, str_repeat( 'é', 1001 ) ) );
	}

	public function test_select_value_must_be_an_option() {
		$field = Definition::validate(
			$this->input(
				array(
					'type'    => 'select',
					'label'   => 'Terms',
					'options' => array( "Net 30's", 'Net 60' ),
				)
			),
			array(),
			array()
		);
		$this->assertSame( "Net 30's", Definition::validate_value( $field, "Net 30\\'s" ) );
		$this->assert_error( 'Terms: choose one of the options.', Definition::validate_value( $field, 'Net 90' ) );
		$this->assert_error( 'Terms: choose one of the options.', Definition::validate_value( $field, '<b>Net 60</b>' ) );
	}

	public function test_checkbox_value() {
		$field = array_merge(
			$this->stored( 'agree', 'Agree' ),
			array(
				'type'     => 'checkbox',
				'required' => true,
			)
		);
		foreach ( array( '1', 1, true, 'on' ) as $ticked ) {
			$this->assertSame( '1', Definition::validate_value( $field, $ticked ) );
		}
		$this->assert_error( 'Agree is a required field.', Definition::validate_value( $field, '' ) );
		$this->assert_error( 'Agree is a required field.', Definition::validate_value( $field, '0' ) );
		$field['required'] = false;
		$this->assertSame( '', Definition::validate_value( $field, 'nope' ) );
	}

	public function test_date_value_must_be_a_calendar_date() {
		$field = array_merge( $this->stored( 'delivery', 'Delivery date' ), array( 'type' => 'date' ) );
		$this->assertSame( '2026-02-28', Definition::validate_value( $field, '2026-02-28' ) );
		foreach ( array( '2026-02-30', '28/02/2026', '2026-2-28' ) as $bad ) {
			$this->assert_error( 'Delivery date: enter a date as YYYY-MM-DD.', Definition::validate_value( $field, $bad ) );
		}
	}

	/**
	 * WC_Checkout caches its fields for the request; a test that filters them clears the cache.
	 */
	private function reset_checkout_fields() {
		$property = new \ReflectionProperty( \WC_Checkout::class, 'fields' );
		$property->setAccessible( true );
		$property->setValue( WC()->checkout(), null );
	}

	private function source( $key, $type = 'text', $options = array(), $condition = null, $cart = null ) {
		$field            = $this->stored( $key );
		$field['type']    = $type;
		$field['options'] = $options;
		if ( null !== $condition ) {
			$field['condition'] = $condition;
		}
		if ( null !== $cart ) {
			$field['cart'] = $cart;
		}
		return $field;
	}

	private function condition( $field, $test, $value = '' ) {
		$condition          = array();
		$condition['field'] = $field;
		$condition['test']  = $test;
		$condition['value'] = $value;
		return $condition;
	}

	private function when_condition( $field, $test, $value = '', $more = array() ) {
		$more['show']         = 'when';
		$more['condition_on'] = '1';
		$more['condition']    = $this->condition( $field, $test, $value );
		return $this->input( $more );
	}

	private function when_cart( $cart ) {
		return $this->input(
			array(
				'show'    => 'when',
				'cart_on' => '1',
				'cart'    => $cart,
			)
		);
	}

	private function validate( $input, $existing = array() ) {
		return Definition::validate( $input, $existing, array() );
	}

	public function test_radio_needs_options_and_stores_them() {
		$this->assert_error( 'Add at least one option', $this->validate( $this->input( array( 'type' => 'radio' ) ) ) );
		$input  = $this->input(
			array(
				'type'    => 'radio',
				'options' => "Email\nPhone",
			)
		);
		$result = $this->validate( $input );
		$this->assertSame( array( 'Email', 'Phone' ), $result['options'] );
	}

	public function test_textarea_values() {
		$field = $this->source( 'notes', 'textarea' );
		$this->assertSame( "a\nbc", Definition::validate_value( $field, "a\nb<b>c</b>" ) );
		$this->assertSame( 1000, strlen( Definition::validate_value( $field, str_repeat( 'x', 1000 ) ) ) );
		$this->assert_error( 'too long', Definition::validate_value( $field, str_repeat( 'x', 1001 ) ) );
	}

	public function test_radio_value_must_be_an_option() {
		$field = $this->source( 'how', 'radio', array( 'Email', 'Phone' ) );
		$this->assertSame( 'Email', Definition::validate_value( $field, 'Email' ) );
		$this->assert_error( 'choose one of the options', Definition::validate_value( $field, 'Fax' ) );
	}

	public function test_condition_source_must_be_always_shown() {
		$plain    = $this->source( 'plain' );
		$existing = array(
			$plain,
			$this->source( 'has_cond', 'text', array(), $this->condition( 'plain', 'any' ) ),
			$this->source( 'has_cart', 'text', array(), null, array( 'products' => array( 1 ) ) ),
		);
		foreach ( array( 'po_number', 'missing', 'has_cond', 'has_cart' ) as $source ) {
			$this->assert_error( 'Choose a field that is always shown', $this->validate( $this->when_condition( $source, 'any' ), $existing ) );
		}
		$result = $this->validate( $this->when_condition( 'plain', 'any' ), $existing );
		$this->assertSame( $this->condition( 'plain', 'any' ), $result['condition'] );
	}

	public function test_a_source_cannot_get_a_rule() {
		$existing = array(
			$this->source( 'po_number' ),
			$this->source( 'child', 'text', array(), $this->condition( 'po_number', 'any' ) ),
			$this->source( 'other' ),
		);
		$input    = $this->when_condition( 'other', 'any', '', array( 'original_key' => 'po_number' ) );
		$this->assert_error( 'so it must always be shown', $this->validate( $input, $existing ) );
	}

	public function test_tests_must_fit_the_source_type() {
		$existing = array(
			$this->source( 'agree', 'checkbox' ),
			$this->source( 'name' ),
			$this->source( 'how', 'select', array( 'A', 'B' ) ),
		);
		$this->assert_error( 'Choose a test', $this->validate( $this->when_condition( 'name', 'checked' ), $existing ) );
		$this->assert_error( 'Choose a test', $this->validate( $this->when_condition( 'agree', 'is', 'x' ), $existing ) );
		$this->assert_error( 'Enter the value', $this->validate( $this->when_condition( 'name', 'is' ), $existing ) );
		$this->assert_error( "Type one of how's options: A, B.", $this->validate( $this->when_condition( 'how', 'is', 'C' ), $existing ) );
		$this->assertIsArray( $this->validate( $this->when_condition( 'how', 'is_not', 'A' ), $existing ) );
		$result = $this->validate( $this->when_condition( 'agree', 'checked', 'junk' ), $existing );
		$this->assertSame( '', $result['condition']['value'] );
	}

	public function test_show_always_stores_no_rules() {
		$input         = $this->when_condition( 'name', 'any', '', array( 'cart_on' => '1' ) );
		$input['show'] = 'always';
		$result        = $this->validate( $input, array( $this->source( 'name' ) ) );
		$this->assertArrayNotHasKey( 'condition', $result );
		$this->assertArrayNotHasKey( 'cart', $result );
		$this->assert_error( 'or pick Always', $this->validate( $this->input( array( 'show' => 'when' ) ) ) );
	}

	public function test_cart_ids_and_limit() {
		$result = $this->validate( $this->when_cart( array( 'products' => array( '3', '3', '-1', 'x', '7' ) ) ) );
		$this->assertSame( array( 3, 7 ), $result['cart']['products'] );
		$this->assert_error( 'Choose at least one', $this->validate( $this->when_cart( array() ) ) );

		$twenty = array(
			'products'   => range( 1, 10 ),
			'categories' => range( 101, 110 ),
		);
		$this->assertIsArray( $this->validate( $this->when_cart( $twenty ) ) );
		$twenty['categories'][] = 111;
		$this->assert_error( 'up to 20 products and categories', $this->validate( $this->when_cart( $twenty ) ) );
	}

	public function test_a_variable_product_in_a_cart_rule_is_recorded() {
		if ( ! class_exists( 'WC_Product_Variable' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$variable = ( new \WC_Product_Variable() )->save();
		$simple   = ( new \WC_Product_Simple() )->save();
		$missing  = $simple + 1000;

		$result = $this->validate( $this->when_cart( array( 'products' => array( $simple, $variable, $missing ) ) ) );
		$this->assertSame( array( $variable ), $result['cart']['variable'] );

		$result = $this->validate( $this->when_cart( array( 'products' => array( $simple, $missing ) ) ) );
		$this->assertArrayNotHasKey( 'variable', $result['cart'], 'an empty list is not stored' );
	}

	public function test_condition_and_cart_together() {
		$input         = $this->when_condition( 'name', 'empty', '', array( 'cart_on' => '1' ) );
		$input['cart'] = array( 'categories' => array( '5' ) );
		$result        = $this->validate( $input, array( $this->source( 'name' ) ) );
		$this->assertSame( 'name', $result['condition']['field'] );
		$this->assertSame( array( 5 ), $result['cart']['categories'] );
	}
}
