<?php
/**
 * Tests for the classic checkout reorder (F4).
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Admin\Sorter;
use Performant\CheckoutFields\Fields\Store;
use WP_UnitTestCase;

/**
 * Covers Admin\Sorter.
 */
class SorterTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		Store::flush();
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		$this->forget_wc_caches();
		unset( $_REQUEST['_wpnonce'], $_GET['tab'] );
		wp_dequeue_script( 'perfcf-sorter' );
		wp_deregister_script( 'perfcf-sorter' );
		parent::tear_down();
	}

	private function store( array $fields, array $core = array() ) {
		$data           = Store::get();
		$data['fields'] = $fields;
		$data['core']   = $core;
		Store::save( $data );
		$this->forget_wc_caches();
	}

	private function forget_wc_caches() {
		foreach ( array( array( WC()->checkout(), 'fields' ), array( WC()->countries, 'locale' ), array( WC()->countries, 'default_address_fields' ) ) as $pair ) {
			if ( property_exists( $pair[0], $pair[1] ) ) {
				$property = new \ReflectionProperty( $pair[0], $pair[1] );
				$property->setAccessible( true );
				$property->setValue( $pair[0], 'fields' === $pair[1] ? null : array() );
			}
		}
	}

	private function field( $key, $location ) {
		return array(
			'key'      => $key,
			'label'    => strtoupper( $key ),
			'type'     => 'text',
			'location' => $location,
		);
	}

	private function save( array $order ) {
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfcf_save_order' );
		return Sorter::save( array( 'order' => $order ) );
	}

	public function test_billing_list_has_core_fields_in_order_and_contact_after_email_without_hidden() {
		$this->store(
			array( $this->field( 'contact', 'contact' ) ),
			array( 'company' => array( 'state' => 'hidden' ) )
		);
		$keys = array_keys( Sorter::lists()['billing'] );
		$this->assertNotContains( 'billing_company', $keys );
		$this->assertContains( 'billing_first_name', $keys );
		$email = array_search( 'billing_email', $keys, true );
		$this->assertSame( 'perfcf_contact', $keys[ $email + 1 ] );
	}

	public function test_saved_order_becomes_priorities_10_20_30() {
		$this->store( array( $this->field( 'a', 'order' ), $this->field( 'b', 'order' ), $this->field( 'c', 'order' ) ) );
		$result = $this->save( array( 'order' => array( 'perfcf_c', 'perfcf_a', 'perfcf_b' ) ) );
		$this->assertArrayHasKey( 'redirect', $result );
		$this->assertSame( array( 'perfcf_c', 'perfcf_a', 'perfcf_b' ), Store::order()['order'] );
		$this->forget_wc_caches();
		$fields = WC()->checkout()->get_checkout_fields()['order'];
		$this->assertSame( 10, $fields['perfcf_c']['priority'] );
		$this->assertSame( 20, $fields['perfcf_a']['priority'] );
		$this->assertSame( 30, $fields['perfcf_b']['priority'] );
	}

	public function test_unknown_keys_and_duplicates_are_dropped() {
		$this->store( array( $this->field( 'a', 'order' ), $this->field( 'b', 'order' ) ) );
		$this->save( array( 'order' => array( 'perfcf_b', 'nope', 'perfcf_b', 'perfcf_a' ) ) );
		$this->assertSame( array( 'perfcf_b', 'perfcf_a' ), Store::order()['order'] );
	}

	private function assert_refused( array $order ) {
		$this->expectException( \WPDieException::class );
		try {
			Sorter::save( array( 'order' => $order ) );
		} finally {
			$this->assertFalse( get_option( Store::OPTION ) );
		}
	}

	public function test_wrong_nonce_stores_nothing() {
		$_REQUEST['_wpnonce'] = 'nope';
		$this->assert_refused( array( 'order' => array( 'perfcf_a' ) ) );
	}

	public function test_missing_nonce_stores_nothing() {
		unset( $_REQUEST['_wpnonce'] );
		$this->assert_refused( array( 'order' => array( 'perfcf_a' ) ) );
	}

	public function test_subscriber_gets_403() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		$this->expectExceptionMessage( '403' );
		$this->save( array( 'order' => array( 'perfcf_a' ) ) );
	}

	public function die_handler() {
		return array( $this, 'throw_status' );
	}

	public function throw_status( $message, $title, $args ) {
		throw new \RuntimeException( (string) $args['response'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	public function test_script_is_enqueued_on_core_tab_only() {
		Screen::add_menu();
		$hook = Screen::hook();
		$this->assertNotSame( '', $hook );

		$_GET['tab'] = 'added';
		Sorter::enqueue( $hook );
		$this->assertFalse( wp_script_is( 'perfcf-sorter', 'enqueued' ) );

		$_GET['tab'] = 'core';
		Sorter::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfcf-sorter', 'enqueued' ) );

		Sorter::enqueue( $hook );
		$this->assertTrue( wp_script_is( 'perfcf-sorter', 'enqueued' ) );
	}
}
