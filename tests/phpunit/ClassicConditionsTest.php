<?php
/**
 * Tests for the classic checkout's condition attributes and script.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Rules;
use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Plugin;
use WP_UnitTestCase;

/**
 * Covers Classic\Conditions (SPEC §9 component 18, F12).
 */
class ClassicConditionsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		wp_dequeue_script( 'perfcf-conditions' );
		wp_deregister_script( 'perfcf-conditions' );
	}

	public function tear_down() {
		delete_option( Store::OPTION );
		Store::flush();
		wp_dequeue_script( 'perfcf-conditions' );
		wp_deregister_script( 'perfcf-conditions' );
		if ( function_exists( 'WC' ) ) {
			$property = new \ReflectionProperty( WC()->checkout(), 'fields' );
			$property->setAccessible( true );
			$property->setValue( WC()->checkout(), null );
		}
		parent::tear_down();
	}

	public function test_conditioned_field_gets_the_three_attributes_and_others_none() {
		$this->store( array( $this->kind(), $this->tax(), $this->field( 'po', 'order' ) ) );

		$fields = $this->fields();

		$attributes = $fields['billing']['perfcf_tax']['custom_attributes'];
		$this->assertSame( 'perfcf_kind', $attributes['data-perfcf-on'] );
		$this->assertSame( 'is', $attributes['data-perfcf-test'] );
		$this->assertSame( 'Business', $attributes['data-perfcf-value'] );
		$this->assertSame( 'perfcf_kind', $fields['shipping']['perfcf_shipping_tax']['custom_attributes']['data-perfcf-on'] );
		$this->assertArrayNotHasKey( 'data-perfcf-on', $fields['order']['perfcf_po']['custom_attributes'] ?? array() );
		$this->assertArrayNotHasKey( 'data-perfcf-on', $fields['billing']['perfcf_kind']['custom_attributes'] ?? array() );
	}

	public function test_condition_with_a_deleted_source_adds_no_attribute() {
		$this->store( array( $this->tax() ) );

		$fields = $this->fields();

		$this->assertArrayNotHasKey( 'custom_attributes', $fields['billing']['perfcf_tax'] );
	}

	public function test_script_is_enqueued_only_when_a_live_condition_exists() {
		$this->store( array( $this->kind(), $this->field( 'po', 'order' ) ) );
		$this->checkout_form_hook();
		$this->assertFalse( wp_script_is( 'perfcf-conditions', 'enqueued' ) );

		$this->store( array( $this->kind(), $this->tax() ) );
		$this->checkout_form_hook();
		$this->assertTrue( wp_script_is( 'perfcf-conditions', 'enqueued' ) );
	}

	public function test_reset_removes_the_hooks() {
		$this->assertNotFalse( has_action( 'woocommerce_before_checkout_form', array( \Performant\CheckoutFields\Classic\Conditions::class, 'enqueue' ) ) );
		Plugin::reset();
		$this->assertFalse( has_action( 'woocommerce_before_checkout_form', array( \Performant\CheckoutFields\Classic\Conditions::class, 'enqueue' ) ) );
		$this->assertFalse( has_filter( 'woocommerce_checkout_fields', array( \Performant\CheckoutFields\Classic\Conditions::class, 'attributes' ) ) );
		Plugin::boot();
	}

	/**
	 * The server's decision (Rules::applies) and the script's switch (assets/js/conditions.js) must agree on every
	 * test, or the shopper sees a field the order then ignores. Change both switches together.
	 */
	public function test_the_server_and_the_script_agree_on_every_test() {
		$source = $this->kind();

		$cases = array(
			array( 'is', 'Business', 'Business', true ),
			array( 'is', 'Private', 'Business', false ),
			array( 'is', ' Business ', 'Business', true ),
			array( 'is_not', 'Private', 'Business', true ),
			array( 'is_not', 'Business', 'Business', false ),
			array( 'any', 'x', '', true ),
			array( 'any', '', '', false ),
			array( 'empty', '', '', true ),
			array( 'empty', 'x', '', false ),
			array( 'checked', '1', '', true ),
			array( 'checked', '', '', false ),
			array( 'not_checked', '', '', true ),
			array( 'not_checked', '1', '', false ),
		);
		foreach ( $cases as list( $test, $posted, $value, $expected ) ) {
			$field = array(
				'key'       => 'tax',
				'condition' => array(
					'field' => 'kind',
					'test'  => $test,
					'value' => $value,
				),
			);
			$this->assertSame(
				$expected,
				Rules::applies( $field, array( 'kind' => $posted ), array(), array( $source ) ),
				"{$test} with posted '{$posted}' against '{$value}'"
			);
		}
	}

	private function checkout_form_hook() {
		ob_start();
		do_action( 'woocommerce_before_checkout_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		ob_end_clean();
	}

	private function fields() {
		$property = new \ReflectionProperty( WC()->checkout(), 'fields' );
		$property->setAccessible( true );
		$property->setValue( WC()->checkout(), null );
		return WC()->checkout()->get_checkout_fields();
	}

	private function store( array $fields ) {
		update_option( Store::OPTION, array( 'fields' => $fields ), true );
		Store::flush();
	}

	private function kind() {
		return $this->field( 'kind', 'contact', 'select', array( 'options' => array( 'Private', 'Business' ) ) );
	}

	private function tax() {
		return $this->field(
			'tax',
			'address',
			'text',
			array(
				'condition' => array(
					'field' => 'kind',
					'test'  => 'is',
					'value' => 'Business',
				),
			)
		);
	}

	private function field( $key, $location, $type = 'text', array $extra = array() ) {
		return array_merge(
			array(
				'key'         => $key,
				'type'        => $type,
				'label'       => ucfirst( $key ),
				'location'    => $location,
				'required'    => false,
				'placeholder' => '',
				'options'     => array(),
			),
			$extra
		);
	}
}
