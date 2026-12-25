<?php
/**
 * Tests for uninstall.php.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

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
}
