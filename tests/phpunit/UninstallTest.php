<?php
/**
 * Tests for uninstall.php.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Performant\CheckoutFields\Lifecycle;
use WC_Order;
use WC_Order_Item_Fee;
use WP_UnitTestCase;

/**
 * Covers what uninstall removes and what it leaves (SPEC §14, F11).
 */
class UninstallTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// WordPress defines this before it loads uninstall.php.
			define( 'WP_UNINSTALL_PLUGIN', 'performant-checkout-fields-for-woocommerce/performant-checkout-fields-for-woocommerce.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
	}

	public function tear_down() {
		remove_all_filters( 'woocommerce_order_query' );
		remove_all_filters( 'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION );
		parent::tear_down();
	}

	/**
	 * Gives the current site both of our options.
	 *
	 * @param bool $keep Keep data on uninstall.
	 * @return void
	 */
	private function store_our_options( $keep ) {
		update_option( 'perfcf_fields', array( 'version' => 1 ), true );
		update_option( 'perfcf_keep_data', $keep ? '1' : '0' );
	}

	private function uninstall() {
		require PERFCF_DIR . '/uninstall.php';
	}

	public function test_keep_data_off_removes_both_options_and_nothing_else() {
		$this->store_our_options( false );
		update_option( 'woocommerce_checkout_phone_field', 'required' );
		update_option( 'unrelated_option', 'stays' );

		$this->uninstall();

		$this->assertFalse( get_option( 'perfcf_fields', false ) );
		$this->assertFalse( get_option( 'perfcf_keep_data', false ) );
		$this->assertSame( 'required', get_option( 'woocommerce_checkout_phone_field' ) );
		$this->assertSame( 'stays', get_option( 'unrelated_option' ) );
	}

	public function test_keep_data_on_removes_nothing() {
		$this->store_our_options( true );

		$this->uninstall();

		$this->assertSame( array( 'version' => 1 ), get_option( 'perfcf_fields' ) );
		$this->assertSame( '1', get_option( 'perfcf_keep_data' ) );
	}

	public function test_multisite_each_site_keeps_or_removes_by_its_own_setting() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: runs in the multisite PHPUnit pass.' );
		}
		$keep   = self::factory()->blog->create();
		$remove = self::factory()->blog->create();
		$sites  = array(
			$keep   => true,
			$remove => false,
		);
		foreach ( $sites as $site => $keep_data ) {
			switch_to_blog( $site );
			$this->store_our_options( $keep_data );
			restore_current_blog();
		}

		$this->uninstall();

		$this->assertSame( get_current_blog_id(), get_main_site_id(), 'uninstall restores the current site' );
		switch_to_blog( $keep );
		$this->assertSame( array( 'version' => 1 ), get_option( 'perfcf_fields' ) );
		$this->assertSame( '1', get_option( 'perfcf_keep_data' ) );
		restore_current_blog();
		switch_to_blog( $remove );
		$this->assertFalse( get_option( 'perfcf_fields', false ) );
		$this->assertFalse( get_option( 'perfcf_keep_data', false ) );
		restore_current_blog();
	}

	/**
	 * SPEC §14, F11, §10: our order meta goes from every order, 500 orders at a time; nothing else changes.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_keep_data_off_removes_our_order_meta_in_batches_of_500( $hpos ) {
		$this->needs_woocommerce();
		$this->use_hpos( $hpos );
		$this->store_our_options( false );
		$ids = array();
		for ( $i = 0; $i < 1001; $i++ ) {
			$ids[] = $this->order( true, 0 === $i % 100 );
		}
		$without = $this->order( false, true );
		$batches = $this->record_batches();

		$this->uninstall();

		$sizes = array_values( array_filter( array_column( $batches->list, 'size' ) ) );
		$this->assertSame( array( 500, 500, 1 ), $sizes );
		$seconds = $batches->list[1]['at'] - $batches->list[0]['at'];
		fwrite( STDOUT, sprintf( "\nUninstall, one batch of 500 orders (%s): %.2f s\n", $hpos ? 'HPOS' : 'legacy', $seconds ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->assertLessThan( 20, $seconds, 'SPEC §10: 20 s per batch' );
		foreach ( $ids as $n => $id ) {
			$this->assert_only_ours_removed( $id, 0 === $n % 100 );
		}
		$this->assert_only_ours_removed( $without, true );
	}

	/**
	 * SPEC §14: with "Keep data" on, every order keeps all of our rows.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_keep_data_on_leaves_every_order_meta_row( $hpos ) {
		$this->needs_woocommerce();
		$this->use_hpos( $hpos );
		$this->store_our_options( true );
		$ids = array( $this->order( true, false ), $this->order( true, true ) );

		$this->uninstall();

		foreach ( $ids as $id ) {
			$this->assertSame( $this->our_meta(), $this->meta_of( $id, true ) );
		}
	}

	public function storages() {
		return array(
			'HPOS'           => array( true ),
			'legacy storage' => array( false ),
		);
	}

	public function test_multisite_only_the_site_without_keep_data_has_its_orders_cleaned() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: runs in the multisite PHPUnit pass.' );
		}
		$this->needs_woocommerce();
		// New test sites have no HPOS tables: legacy storage, which is per site through the posts tables.
		$this->use_hpos( false );
		$orders   = array();
		$settings = array(
			'keep'  => true,
			'clean' => false,
		);
		foreach ( $settings as $name => $keep_data ) {
			$site = self::factory()->blog->create();
			switch_to_blog( $site );
			$this->store_our_options( $keep_data );
			$orders[ $name ] = array( $site, $this->order( true, false ) );
			restore_current_blog();
		}

		$this->uninstall();

		switch_to_blog( $orders['keep'][0] );
		$this->assertSame( $this->our_meta(), $this->meta_of( $orders['keep'][1], true ) );
		restore_current_blog();
		switch_to_blog( $orders['clean'][0] );
		$this->assertSame( array(), $this->meta_of( $orders['clean'][1], true ) );
		$this->assertSame( 'stays', wc_get_order( $orders['clean'][1] )->get_meta( 'other_plugin' ) );
		restore_current_blog();
	}

	public function test_our_meta_keys_are_the_prefixed_ones_only() {
		foreach ( array_keys( $this->our_meta() ) as $key ) {
			$this->assertTrue( Lifecycle::is_our_meta_key( $key ), $key );
		}
		foreach ( array( 'other_plugin', '_wc_other/acme/note', '_billing_email', 'perfcf_po_number', '_wc_other/perfcfx/a' ) as $key ) {
			$this->assertFalse( Lifecycle::is_our_meta_key( $key ), $key );
		}
	}

	/**
	 * Every kind of meta row we write: labels, not collected, classic values and block values (in key order).
	 *
	 * @return array<string, mixed>
	 */
	private function our_meta() {
		return array(
			'_perfcf_labels'             => array( 'po_number' => 'PO number' ),
			'_perfcf_not_collected'      => array( 'po_number' ),
			'_perfcf_po_number'          => 'PO-7',
			'_perfcf_shipping_floor'     => '3',
			'_wc_billing/perfcf/vat'     => 'GB1',
			'_wc_other/perfcf/po_number' => 'PO-8',
			'_wc_shipping/perfcf/vat'    => 'GB2',
		);
	}

	/**
	 * Saves an order with a total, another plugin's meta and, optionally, our meta and a fee line.
	 *
	 * @param bool $ours     Add our meta.
	 * @param bool $with_fee Add a line item.
	 * @return int The order ID.
	 */
	private function order( $ours, $with_fee ) {
		$order = new WC_Order();
		$order->set_total( '12.34' );
		$order->update_meta_data( 'other_plugin', 'stays' );
		$order->update_meta_data( '_wc_other/acme/note', 'stays too' );
		foreach ( $ours ? $this->our_meta() : array() as $key => $value ) {
			$order->update_meta_data( $key, $value );
		}
		if ( $with_fee ) {
			$fee = new WC_Order_Item_Fee();
			$fee->set_name( 'Handling' );
			$fee->set_total( '2' );
			$order->add_item( $fee );
		}
		$order->save();
		return $order->get_id();
	}

	/**
	 * The order's meta, read from storage, keeping only ours or only the others.
	 *
	 * @param int  $id   Order ID.
	 * @param bool $ours Return our rows (true) or everyone else's (false).
	 * @return array<string, mixed>
	 */
	private function meta_of( $id, $ours ) {
		wp_cache_flush();
		$meta = array();
		// WooCommerce writes its own address search index on every HPOS order update; it is not other meta we keep.
		$index = array( '_billing_address_index', '_shipping_address_index' );
		foreach ( wc_get_order( $id )->get_meta_data() as $row ) {
			if ( in_array( $row->key, $index, true ) ) {
				continue;
			}
			if ( Lifecycle::is_our_meta_key( $row->key ) === $ours ) {
				$meta[ $row->key ] = $row->value;
			}
		}
		ksort( $meta );
		return $meta;
	}

	private function assert_only_ours_removed( $id, $with_fee ) {
		$this->assertSame( array(), $this->meta_of( $id, true ), "order $id" );
		$this->assertSame(
			array(
				'_wc_other/acme/note' => 'stays too',
				'other_plugin'        => 'stays',
			),
			$this->meta_of( $id, false ),
			"order $id"
		);
		$order = wc_get_order( $id );
		$this->assertSame( '12.34', $order->get_total(), "order $id" );
		$this->assertCount( $with_fee ? 1 : 0, $order->get_items( 'fee' ), "order $id" );
	}

	/**
	 * Records the size and time of each of our batch queries.
	 *
	 * @return \stdClass With `list`: one `array( 'size' => int, 'at' => float )` per query.
	 */
	private function record_batches() {
		$batches       = new \stdClass();
		$batches->list = array();
		add_filter(
			'woocommerce_order_query',
			static function ( $results, $args ) use ( $batches ) {
				if ( isset( $args['meta_key'] ) && '_perfcf_labels' === $args['meta_key'] ) {
					$batches->list[] = array(
						'size' => is_array( $results ) ? count( $results ) : 0,
						'at'   => microtime( true ),
					);
				}
				return $results;
			},
			10,
			2
		);
		return $batches;
	}

	private function needs_woocommerce() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
	}

	/**
	 * Switches the order storage for this test, as ClassicSaveTest does.
	 *
	 * @param bool $on Whether HPOS is on.
	 */
	private function use_hpos( $on ) {
		wc_get_container()->get( DataSynchronizer::class )->create_database_tables();
		$value = $on ? 'yes' : 'no';
		add_filter(
			'pre_option_' . CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION,
			static function () use ( $value ) {
				return $value;
			}
		);
	}
}
