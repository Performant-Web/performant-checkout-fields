<?php
/**
 * Tests for the lifecycle: the WooCommerce requirement and the upgrade routine.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Lifecycle;
use Performant\CheckoutFields\Plugin;
use WP_UnitTestCase;

/**
 * Covers Lifecycle and the gate in Plugin::boot().
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		Store::flush();
	}

	public function tear_down() {
		Lifecycle::override_wc_version( null );
		Lifecycle::set_migrations( null );
		Store::flush();
		parent::tear_down();
	}

	public function test_min_wc_matches_the_plugin_header() {
		$header = get_file_data( PERFCF_FILE, array( 'wc' => 'WC requires at least' ) );
		$this->assertSame( $header['wc'], Lifecycle::MIN_WC );
	}

	public function test_woocommerce_ready_compares_the_version() {
		$this->assertFalse( Lifecycle::woocommerce_ready( '11.1.0' ) );
		$this->assertTrue( Lifecycle::woocommerce_ready( '11.2.0' ) );
		$this->assertTrue( Lifecycle::woocommerce_ready( '11.3.0-rc.1' ) );
	}

	public function test_woocommerce_ready_is_false_when_woocommerce_is_not_loaded() {
		Lifecycle::override_wc_version( '' );
		$this->assertFalse( Lifecycle::woocommerce_ready() );
		if ( ! defined( 'WC_VERSION' ) ) {
			Lifecycle::override_wc_version( null );
			$this->assertFalse( Lifecycle::woocommerce_ready() );
		}
	}

	public function test_boot_registers_no_component_when_woocommerce_is_not_ready() {
		Lifecycle::override_wc_version( '11.1.0' );
		$loaded_before = did_action( 'perfcf_loaded' );
		Plugin::reset();
		Plugin::boot();

		foreach ( array( 'admin_menu', 'woocommerce_checkout_fields', 'woocommerce_init', 'admin_init' ) as $hook ) {
			$this->assertSame( array(), $this->our_callbacks( $hook ), $hook );
		}
		$this->assertSame( 1, did_action( 'perfcf_loaded' ) - $loaded_before );
	}

	public function test_boot_registers_the_upgrade_when_woocommerce_is_ready() {
		Lifecycle::override_wc_version( Lifecycle::MIN_WC );
		Plugin::reset();
		Plugin::boot();

		$this->assertSame( 10, has_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) ) );
	}

	public function test_maybe_upgrade_without_the_option_creates_none() {
		$ran = 0;
		Lifecycle::set_migrations( $this->counting_migration( $ran ) );
		Lifecycle::maybe_upgrade();

		$this->assertFalse( get_option( Store::OPTION, false ) );
		$this->assertSame( 0, $ran );
	}

	public function test_maybe_upgrade_without_the_option_adds_no_query() {
		global $wpdb;
		// As on an admin page load: the autoloaded options are in memory, the "not found" memo is not.
		wp_cache_delete( 'notoptions', 'options' );
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		Lifecycle::maybe_upgrade();
		$this->assertSame( $before, $wpdb->num_queries, 'an admin page does no query for an option that was never saved (SPEC §10)' );
	}

	public function test_maybe_upgrade_runs_each_migration_once() {
		update_option( Store::OPTION, array( 'version' => 0 ), true );
		$ran = 0;
		Lifecycle::set_migrations( $this->counting_migration( $ran ) );

		Lifecycle::maybe_upgrade();
		$this->assertSame( 1, $ran );
		$this->assertSame( Store::VERSION, get_option( Store::OPTION )['version'] );
		$this->assertSame( 'migrated', get_option( Store::OPTION )['fields'][0]['label'] );

		Lifecycle::maybe_upgrade();
		$this->assertSame( 1, $ran );
	}

	public function test_maybe_upgrade_runs_migrations_in_version_order() {
		update_option( Store::OPTION, array( 'version' => 0 ), true );
		$order = array();
		Lifecycle::set_migrations(
			array(
				1 => static function ( $data ) use ( &$order ) {
					$order[] = 1;
					return $data;
				},
				0 => static function ( $data ) use ( &$order ) {
					$order[] = 0;
					return $data;
				},
			)
		);
		Lifecycle::maybe_upgrade();

		$this->assertSame( array( 1 ), $order, 'only migrations above the stored version run' );
	}

	public function test_the_upgrade_records_the_variable_products_of_each_cart_rule() {
		if ( ! class_exists( 'WC_Product_Variable' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$variable = ( new \WC_Product_Variable() )->save();
		$simple   = ( new \WC_Product_Simple() )->save();
		$cart     = static function ( array $products ) {
			return array(
				'products'   => $products,
				'categories' => array(),
			);
		};
		update_option(
			Store::OPTION,
			array(
				'version' => 1,
				'fields'  => array(
					array(
						'key'  => 'gift_note',
						'cart' => $cart( array( $simple, $variable ) ),
					),
					array(
						'key'  => 'po_number',
						'cart' => $cart( array( $simple ) ),
					),
					array( 'key' => 'plain' ),
				),
			),
			true
		);

		Lifecycle::maybe_upgrade();
		$fields = get_option( Store::OPTION )['fields'];

		$this->assertSame( Store::VERSION, get_option( Store::OPTION )['version'] );
		$this->assertSame( array( $variable ), $fields[0]['cart']['variable'] );
		$this->assertSame( $cart( array( $simple ) ), $fields[1]['cart'] );
		$this->assertSame( array( 'key' => 'plain' ), $fields[2] );
	}

	/**
	 * A migration to version 1 that counts its runs and adds a field.
	 *
	 * @param int $ran Run count.
	 * @return array<int, callable>
	 */
	private function counting_migration( &$ran ) {
		return array(
			1 => static function ( $data ) use ( &$ran ) {
				++$ran;
				$data['fields'] = array(
					array(
						'key'   => 'po_number',
						'label' => 'migrated',
					),
				);
				return $data;
			},
		);
	}

	/**
	 * Callbacks of ours on a hook.
	 *
	 * @param string $hook Hook name.
	 * @return string[]
	 */
	private function our_callbacks( $hook ) {
		global $wp_filter;
		$ours = array();
		if ( ! isset( $wp_filter[ $hook ] ) ) {
			return $ours;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$class    = is_array( $function ) ? ( is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0] ) : '';
				if ( 0 === strpos( ltrim( $class, '\\' ), 'Performant\\CheckoutFields\\' ) ) {
					$ours[] = $class . '::' . $function[1];
				}
			}
		}
		return $ours;
	}
}
