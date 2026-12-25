<?php
/**
 * Tests for the fields store.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use WP_UnitTestCase;

/**
 * Covers Fields\Store.
 */
class StoreTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		Store::flush();
	}

	private function empty_shape() {
		return array(
			'version'      => 1,
			'fields'       => array(),
			'core'         => array(),
			'order'        => array(),
			'deleted_keys' => array(),
		);
	}

	private function field( $key ) {
		return array(
			'key'         => $key,
			'type'        => 'text',
			'label'       => $key,
			'location'    => 'billing',
			'required'    => false,
			'placeholder' => '',
			'options'     => array(),
		);
	}

	public function test_no_option_gives_the_empty_shape_and_creates_no_row() {
		$this->assertSame( $this->empty_shape(), Store::get() );
		$this->assertFalse( get_option( Store::OPTION, false ) );
	}

	public function test_save_round_trips_with_autoload_on() {
		$data           = $this->empty_shape();
		$data['fields'] = array( $this->field( 'po_number' ) );
		$data['core']   = array(
			'company' => array(
				'state'       => 'hidden',
				'label'       => '',
				'placeholder' => '',
			),
		);
		$data['order']  = array( 'order' => array( 'perfcf_po_number' ) );
		$this->assertTrue( Store::save( $data ) );
		Store::flush();
		$this->assertSame( $data, Store::get() );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Store::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'on', 'yes', 'auto-on', 'auto' ) );
	}

	public function test_corrupt_options_read_as_normalised() {
		foreach ( array( 'garbage', 42 ) as $bad ) {
			update_option( Store::OPTION, $bad );
			Store::flush();
			$this->assertSame( $this->empty_shape(), Store::get() );
		}
		update_option( Store::OPTION, array( 'fields' => array( $this->field( 'a' ) ) ) );
		Store::flush();
		$this->assertSame( array(), Store::core() );
		$this->assertCount( 1, Store::fields() );
	}

	public function test_more_than_30_fields_is_refused() {
		$this->assertTrue( Store::save( $this->empty_shape() ) );
		$before = get_option( Store::OPTION );
		$data   = $this->empty_shape();
		for ( $i = 0; $i < 31; $i++ ) {
			$data['fields'][] = $this->field( 'f' . $i );
		}
		$this->assertFalse( Store::save( $data ) );
		$this->assertSame( $before, get_option( Store::OPTION ) );
	}

	public function test_protected_fields_cannot_be_hidden_or_optional() {
		foreach ( array(
			array( 'country', 'hidden' ),
			array( 'postcode', 'optional' ),
		) as $case ) {
			$data                     = $this->empty_shape();
			$data['core'][ $case[0] ] = array( 'state' => $case[1] );
			$this->assertFalse( Store::save( $data ) );
			$this->assertFalse( get_option( Store::OPTION, false ) );
		}
		$data                    = $this->empty_shape();
		$data['core']['country'] = array(
			'state' => 'default',
			'label' => 'Land',
		);
		$this->assertTrue( Store::save( $data ) );
		$this->assertSame( 'Land', Store::core()['country']['label'] );
	}

	public function test_delete_field() {
		$data           = $this->empty_shape();
		$data['fields'] = array( $this->field( 'po_number' ), $this->field( 'other' ) );
		$data['order']  = array( 'order' => array( 'perfcf_po_number', 'perfcf_other', 'order_comments' ) );
		Store::save( $data );

		$this->assertTrue( Store::delete_field( 'po_number' ) );
		Store::flush();
		$this->assertCount( 1, Store::fields() );
		$this->assertSame( 'other', Store::fields()[0]['key'] );
		$this->assertSame( array( 'perfcf_other', 'order_comments' ), Store::order()['order'] );
		$this->assertSame( array( 'po_number' ), Store::deleted_keys() );
	}

	public function test_second_get_adds_no_queries() {
		global $wpdb;
		Store::get();
		$before = $wpdb->num_queries;
		Store::get();
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
