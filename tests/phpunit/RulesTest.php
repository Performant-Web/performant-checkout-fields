<?php
/**
 * Tests for the field rules.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Rules;
use WP_UnitTestCase;

/**
 * Covers Fields\Rules (SPEC §12 F12, F13 rows).
 */
class RulesTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'perfcf_field_applies' );
		parent::tear_down();
	}

	/**
	 * The stored fields: a select, a checkbox and the conditioned field.
	 *
	 * @return array<mixed>
	 */
	private function fields() {
		return array(
			array(
				'key'  => 'type',
				'type' => 'select',
			),
			array(
				'key'  => 'agree',
				'type' => 'checkbox',
			),
			array( 'key' => 'tax_id' ),
		);
	}

	/**
	 * Ids as the caller passes them.
	 *
	 * @param int[] $products   Product ids.
	 * @param int[] $categories Category ids.
	 * @return array<string,int[]>
	 */
	private function ids( $products, $categories = array() ) {
		return array(
			'products'   => $products,
			'categories' => $categories,
		);
	}

	/**
	 * A field with a condition.
	 *
	 * @param string $test   Test name.
	 * @param string $value  Compared value.
	 * @param string $source Source key.
	 * @return array<mixed>
	 */
	private function field( $test, $value = '', $source = 'type' ) {
		return array(
			'key'       => 'tax_id',
			'condition' => array(
				'field' => $source,
				'test'  => $test,
				'value' => $value,
			),
		);
	}

	/**
	 * Each condition test against a posted value.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function condition_cases() {
		return array(
			'is true'                   => array( 'is', 'Business', 'type', 'Business', true ),
			'is false'                  => array( 'is', 'Business', 'type', 'Private', false ),
			'is empty value'            => array( 'is', 'Business', 'type', '', false ),
			'is is case-sensitive'      => array( 'is', 'Business', 'type', 'business', false ),
			'is_not true'               => array( 'is_not', 'Business', 'type', 'Private', true ),
			'is_not false'              => array( 'is_not', 'Business', 'type', 'Business', false ),
			'is_not empty value'        => array( 'is_not', 'Business', 'type', '', true ),
			'any true'                  => array( 'any', '', 'type', 'x', true ),
			'any false'                 => array( 'any', '', 'type', '  ', false ),
			'empty true'                => array( 'empty', '', 'type', '', true ),
			'empty false'               => array( 'empty', '', 'type', 'x', false ),
			'checked true'              => array( 'checked', '', 'agree', '1', true ),
			'checked false'             => array( 'checked', '', 'agree', '', false ),
			'not_checked true'          => array( 'not_checked', '', 'agree', '', true ),
			'not_checked false'         => array( 'not_checked', '', 'agree', '1', false ),
			'option edited out is'      => array( 'is', 'Gone', 'type', 'Business', false ),
			'option edited out is_not'  => array( 'is_not', 'Gone', 'type', 'Business', true ),
			'deleted source is ignored' => array( 'is', 'Business', 'deleted', 'Private', true ),
		);
	}

	/**
	 * The condition decides as written.
	 *
	 * @dataProvider condition_cases
	 *
	 * @param string $test     Test name.
	 * @param string $value    Compared value.
	 * @param string $source   Source key.
	 * @param string $posted   Posted value.
	 * @param bool   $expected Expected result.
	 */
	public function test_condition( $test, $value, $source, $posted, $expected ) {
		$field  = $this->field( $test, $value, $source );
		$values = array( $source => $posted );
		$this->assertSame( $expected, Rules::applies( $field, $values, array(), $this->fields() ) );
	}

	public function test_a_deleted_source_gives_no_condition() {
		$this->assertNull( Rules::condition( $this->field( 'is', 'x', 'deleted' ), $this->fields() ) );
		$this->assertSame(
			array(
				'field' => 'type',
				'test'  => 'is',
				'value' => 'Business',
			),
			Rules::condition( $this->field( 'is', 'Business' ), $this->fields() )
		);
		$this->assertNull( Rules::condition( array( 'key' => 'tax_id' ), $this->fields() ) );
	}

	public function test_a_field_without_rules_applies() {
		$this->assertTrue( Rules::applies( array( 'key' => 'x' ), array(), array(), array() ) );
	}

	/**
	 * Cart rules against carts.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function cart_cases() {
		$rule = array(
			'products'   => array( 5 ),
			'categories' => array( 9 ),
		);
		return array(
			'product in cart'  => array( $rule, $this->ids( array( 5 ), array() ), true ),
			'category in cart' => array( $rule, $this->ids( array( 1 ), array( 9 ) ), true ),
			'neither'          => array( $rule, $this->ids( array( 1 ), array( 2 ) ), false ),
			'empty cart'       => array( $rule, $this->ids( array(), array() ), false ),
			'both lists empty' => array( $this->ids( array(), array() ), $this->ids( array( 1 ), array() ), true ),
			'21 ids'           => array( $this->ids( range( 1, 21 ) ), $this->ids( array( 21 ), array() ), true ),
		);
	}

	/**
	 * The cart rule decides as written.
	 *
	 * @dataProvider cart_cases
	 *
	 * @param array<mixed> $rule     The field's cart rule.
	 * @param array<mixed> $cart     The cart's ids.
	 * @param bool         $expected Expected result.
	 */
	public function test_cart_rule( $rule, $cart, $expected ) {
		$field = array(
			'key'  => 'gift',
			'cart' => $rule,
		);
		$this->assertSame( $expected, Rules::applies( $field, array(), $cart, array() ) );
	}

	public function test_condition_and_cart_rule_must_both_hold() {
		$field         = $this->field( 'is', 'Business' );
		$field['cart'] = $this->ids( array( 5 ) );
		$in            = $this->ids( array( 5 ) );
		$out           = $this->ids( array( 6 ) );
		$business      = array( 'type' => 'Business' );
		$private       = array( 'type' => 'Private' );

		$this->assertTrue( Rules::applies( $field, $business, $in, $this->fields() ) );
		$this->assertFalse( Rules::applies( $field, $business, $out, $this->fields() ) );
		$this->assertFalse( Rules::applies( $field, $private, $in, $this->fields() ) );
	}

	public function test_the_filter_can_hide_a_field() {
		add_filter( 'perfcf_field_applies', '__return_false' );
		$this->assertFalse( Rules::applies( array( 'key' => 'x' ), array(), array(), array() ) );
	}

	public function test_the_filter_cannot_show_a_field_whose_condition_fails() {
		add_filter( 'perfcf_field_applies', '__return_true' );
		$field = $this->field( 'is', 'Business' );
		$this->assertFalse( Rules::applies( $field, array( 'type' => 'Private' ), array(), $this->fields() ) );
	}

	public function test_the_filter_cannot_show_a_field_whose_cart_rule_fails() {
		add_filter( 'perfcf_field_applies', '__return_true' );
		$field         = array( 'key' => 'gift' );
		$field['cart'] = $this->ids( array( 5 ) );
		$this->assertFalse( Rules::applies( $field, array(), $this->ids( array( 6 ) ), array() ) );
	}

	public function test_the_filter_runs_only_for_a_field_that_applies() {
		$calls = 0;
		add_filter(
			'perfcf_field_applies',
			function ( $applies ) use ( &$calls ) {
				++$calls;
				return $applies;
			}
		);
		$failing = $this->field( 'is', 'Business' );
		Rules::applies( $failing, array( 'type' => 'Private' ), array(), $this->fields() );
		$this->assertSame( 0, $calls );

		$holding = $this->field( 'is', 'Business' );
		Rules::applies( $holding, array( 'type' => 'Business' ), array(), $this->fields() );
		$this->assertSame( 1, $calls );
	}

	public function test_the_filter_gets_true_when_the_field_applies() {
		$received = null;
		add_filter(
			'perfcf_field_applies',
			function ( $applies ) use ( &$received ) {
				$received = $applies;
				return $applies;
			}
		);
		Rules::applies( $this->field( 'is', 'Business' ), array( 'type' => 'Business' ), array(), $this->fields() );
		$this->assertTrue( $received );
	}

	public function test_has_cart_rule_and_needs_categories() {
		$products   = array( 'cart' => $this->ids( array( 1 ), array() ) );
		$categories = array( 'cart' => $this->ids( array(), array( 2 ) ) );
		$this->assertTrue( Rules::has_cart_rule( $products ) );
		$this->assertFalse( Rules::has_cart_rule( array( 'key' => 'x' ) ) );
		$this->assertFalse( Rules::has_cart_rule( array( 'cart' => $this->ids( array(), array() ) ) ) );
		$this->assertFalse( Rules::needs_categories( array( $products, array( 'key' => 'x' ) ) ) );
		$this->assertTrue( Rules::needs_categories( array( $products, $categories ) ) );
	}

	public function test_applies_runs_no_query() {
		global $wpdb;
		$field         = $this->field( 'is', 'Business' );
		$field['cart'] = $this->ids( array( 5 ), array( 9 ) );
		$before        = $wpdb->num_queries;
		Rules::applies( $field, array( 'type' => 'Business' ), $this->ids( array( 5 ), array() ), $this->fields() );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}
}
