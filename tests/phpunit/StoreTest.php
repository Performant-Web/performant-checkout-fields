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
			'version'      => Store::VERSION,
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

	public function test_deleting_a_product_removes_its_id_from_every_rule_and_keeps_the_rest() {
		$this->needs_woocommerce();
		$seven = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->save_rules(
			array(
				'a' => array( array( $seven, $other ), array( 3 ) ),
				'b' => array( array( $seven ), array( 3 ) ),
				'c' => array( array( $seven ), array() ),
			)
		);

		wp_delete_post( $seven, true );
		$fields = Store::fields();

		$this->assertSame( array( $other ), $fields[0]['cart']['products'] );
		$this->assertSame( array( 3 ), $fields[0]['cart']['categories'] );
		$this->assertSame( array(), $fields[1]['cart']['products'] );
		$this->assertSame(
			array(
				'products'   => array(),
				'categories' => array(),
			),
			$fields[2]['cart']
		);
		Store::flush();
		$this->assertSame( $fields, Store::fields(), 'Saved, not only cached.' );
	}

	public function test_deleting_a_product_in_no_rule_writes_nothing() {
		$this->needs_woocommerce();
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->save_rules( array( 'a' => array( array( $product + 1000 ), array() ) ) );
		$stored = get_option( Store::OPTION );
		$writes = 0;
		add_filter(
			'pre_update_option_' . Store::OPTION,
			static function ( $value ) use ( &$writes ) {
				++$writes;
				return $value;
			}
		);

		wp_delete_post( $product, true );

		$this->assertSame( 0, $writes );
		$this->assertSame( $stored, get_option( Store::OPTION ) );
	}

	public function test_deleting_a_category_removes_its_id_from_every_rule() {
		$this->needs_woocommerce();
		$gifts = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Gifts',
			)
		);
		$this->save_rules( array( 'a' => array( array( 5 ), array( $gifts, 9 ) ) ) );

		wp_delete_term( $gifts, 'product_cat' );

		$this->assertSame( array( 9 ), Store::fields()[0]['cart']['categories'] );
		$this->assertSame( array( 5 ), Store::fields()[0]['cart']['products'] );
	}

	public function test_a_named_product_made_variable_updates_the_rule_with_one_write() {
		$this->needs_woocommerce();
		$product = new \WC_Product_Simple();
		$product->save();
		$id = $product->get_id();
		$this->save_rules(
			array(
				'a' => array( array( 5, $id ), array() ),
				'b' => array( array( $id ), array() ),
				'c' => array( array( 5 ), array() ),
			)
		);
		$writes = $this->count_writes();

		$variable = new \WC_Product_Variable( $id );
		$variable->save();
		$fields = Store::fields();

		$this->assertSame( 1, $writes() );
		$this->assertSame( array( $id ), $fields[0]['cart']['variable'] );
		$this->assertSame( array( $id ), $fields[1]['cart']['variable'] );
		$this->assertArrayNotHasKey( 'variable', $fields[2]['cart'] );

		do_action( 'woocommerce_product_type_changed', $variable, 'variable', 'simple' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$this->assertArrayNotHasKey( 'variable', Store::fields()[0]['cart'], 'an empty list is removed' );
	}

	public function test_changing_a_product_no_rule_names_writes_nothing() {
		$this->needs_woocommerce();
		$product = new \WC_Product_Simple();
		$product->save();
		$this->save_rules( array( 'a' => array( array( $product->get_id() + 1000 ), array() ) ) );
		$writes = $this->count_writes();

		$variable = new \WC_Product_Variable( $product->get_id() );
		$variable->save();

		$this->assertSame( 0, $writes() );
	}

	public function test_deleting_a_variable_product_drops_it_from_the_variable_list() {
		$this->needs_woocommerce();
		$product = ( new \WC_Product_Variable() )->save();
		$field   = $this->field( 'a' );

		$field['cart'] = array(
			'products'   => array( 5, $product ),
			'categories' => array(),
			'variable'   => array( $product ),
		);
		$this->assertTrue( Store::save( array( 'fields' => array( $field ) ) ) );

		wp_delete_post( $product, true );

		$this->assertSame(
			array(
				'products'   => array( 5 ),
				'categories' => array(),
			),
			Store::fields()[0]['cart']
		);
	}

	/**
	 * Counts writes of the option from now on.
	 *
	 * @return callable(): int
	 */
	private function count_writes() {
		$writes = 0;
		add_filter(
			'pre_update_option_' . Store::OPTION,
			static function ( $value ) use ( &$writes ) {
				++$writes;
				return $value;
			}
		);
		return static function () use ( &$writes ) {
			return $writes;
		};
	}

	/**
	 * Saves one field per entry with the given cart rule.
	 *
	 * @param array<string, array{0: int[], 1: int[]}> $rules Product and category ids by field key.
	 */
	private function save_rules( array $rules ) {
		$fields = array();
		foreach ( $rules as $key => $ids ) {
			$field         = $this->field( $key );
			$field['cart'] = array(
				'products'   => $ids[0],
				'categories' => $ids[1],
			);
			$fields[]      = $field;
		}
		$this->assertTrue( Store::save( array( 'fields' => $fields ) ) );
	}

	private function needs_woocommerce() {
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded: the delete hooks are registered with the components.' );
		}
	}
}
