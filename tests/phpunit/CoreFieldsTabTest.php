<?php
/**
 * Tests for the Core fields tab.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Fields\Store;
use WP_UnitTestCase;

/**
 * Covers the Core fields tab of Admin\Screen.
 */
class CoreFieldsTabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		Store::flush();
		unset( $GLOBALS['perfcf_screen_state'] );
		$_GET['tab'] = 'core';
		$admin       = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		unset( $_REQUEST['_wpnonce'], $_GET['tab'] );
		parent::tear_down();
	}

	private function render() {
		ob_start();
		Screen::render();
		return ob_get_clean();
	}

	private function post( array $core ) {
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfcf_save_core' );
		return Screen::process(
			array(
				'perfcf_action' => 'core',
				'core'          => $core,
			)
		);
	}

	public function test_protected_rows_are_locked_with_reason_and_company_is_not() {
		$html = $this->render();
		foreach ( array( 'country', 'state', 'postcode', 'city', 'address_1', 'email', 'first_name', 'last_name' ) as $name ) {
			preg_match( '/<tr data-perfcf-core="' . $name . '">.*?<\/tr>/s', $html, $row );
			$this->assertNotEmpty( $row, $name );
			$this->assertSame( 2, preg_match_all( '/<option value="(optional|hidden)"[^>]*disabled/', $row[0] ), $name );
			$this->assertStringContainsString( 'need this field', $row[0], $name );
		}
		preg_match( '/<tr data-perfcf-core="company">.*?<\/tr>/s', $html, $row );
		$this->assertStringNotContainsString( 'disabled', $row[0] );
		$this->assertStringNotContainsString( 'dashicons-lock', $row[0] );
	}

	public function test_hiding_a_protected_field_is_refused_and_nothing_is_stored() {
		$core   = array(
			'country' => array( 'state' => 'hidden' ),
			'company' => array( 'state' => 'hidden' ),
		);
		$result = $this->post( $core );
		$this->assertArrayNotHasKey( 'redirect', $result );
		$this->assertStringContainsString( "Country can't be hidden or made optional", $result['error'] );
		$this->assertFalse( get_option( Store::OPTION ) );
	}

	public function test_hide_company_and_require_phone_are_stored() {
		$result = $this->post(
			array(
				'company' => array( 'state' => 'hidden' ),
				'phone'   => array(
					'state' => 'required',
					'label' => '<b>Mobile</b>',
				),
			)
		);
		$this->assertArrayHasKey( 'redirect', $result );
		Store::flush();
		$core = Store::core();
		$this->assertSame( 'hidden', $core['company']['state'] );
		$this->assertSame( 'required', $core['phone']['state'] );
		$this->assertSame( 'Mobile', $core['phone']['label'] );
	}

	public function test_subscriber_gets_403_and_stores_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( \WPDieException::class );
		try {
			$this->post( array( 'company' => array( 'state' => 'hidden' ) ) );
		} finally {
			$this->assertFalse( get_option( Store::OPTION ) );
		}
	}

	private function assert_refused( array $post ) {
		$this->expectException( \WPDieException::class );
		try {
			Screen::process( $post );
		} finally {
			$this->assertFalse( get_option( Store::OPTION ) );
		}
	}

	public function test_wrong_nonce_stores_nothing() {
		$_REQUEST['_wpnonce'] = 'nope';
		$this->assert_refused(
			array(
				'perfcf_action' => 'core',
				'core'          => array( 'company' => array( 'state' => 'hidden' ) ),
			)
		);
	}

	public function test_missing_nonce_stores_nothing() {
		unset( $_REQUEST['_wpnonce'] );
		$this->assert_refused(
			array(
				'perfcf_action' => 'core',
				'core'          => array( 'company' => array( 'state' => 'hidden' ) ),
			)
		);
	}

	public function test_block_column_and_notes() {
		$html = $this->render();
		$this->assertSame( 9, substr_count( $html, 'Not changeable on the block checkout' ) );
		$this->assertSame( 3, substr_count( $html, 'Uses the classic setting' ) );
		$this->assertSame( 9, substr_count( $html, 'removing-checkout-fields.md' ) );
		$this->assertStringContainsString( 'skips the shipping fields for orders with only virtual products', $html );
		$this->assertStringContainsString( 'fields added in Address appear at the end', $html );
	}

	private function field( $key ) {
		return array(
			'key'         => $key,
			'type'        => 'text',
			'label'       => $key,
			'location'    => 'order',
			'required'    => false,
			'placeholder' => '',
			'options'     => array(),
		);
	}

	public function test_rendering_stays_within_the_query_budget() {
		global $wpdb;
		$fields = array();
		for ( $i = 1; $i <= Store::MAX_FIELDS; $i++ ) {
			$fields[] = $this->field( 'f' . $i );
		}
		Store::save( array( 'fields' => $fields ) );
		$this->post(
			array(
				'company' => array( 'state' => 'hidden' ),
				'phone'   => array( 'state' => 'required' ),
			)
		);
		Store::flush();

		$before = $wpdb->num_queries;
		$this->render();
		$this->assertLessThanOrEqual( 25, $wpdb->num_queries - $before );
	}
}
