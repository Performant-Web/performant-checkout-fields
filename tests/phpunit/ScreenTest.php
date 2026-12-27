<?php
/**
 * Tests for the Added fields screen.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Fields\Store;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		delete_option( Screen::KEEP_DATA );
		Store::flush();
		unset( $GLOBALS['perfcf_screen_state'], $_GET['action'], $_GET['key'] );
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		unset( $_REQUEST['_wpnonce'], $_GET['action'], $_GET['key'] );
		parent::tear_down();
	}

	private function nonce( $action ) {
		$_REQUEST['_wpnonce'] = wp_create_nonce( $action );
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

	private function render() {
		ob_start();
		Screen::render();
		return ob_get_clean();
	}

	public function test_submenu_is_registered_under_woocommerce() {
		global $submenu;
		set_current_screen( 'dashboard' );
		Screen::add_menu();
		$found = array_filter(
			$submenu['woocommerce'] ?? array(),
			static function ( $item ) {
				return 'perfcf' === $item[2] && 'manage_woocommerce' === $item[1];
			}
		);
		$this->assertNotEmpty( $found );
	}

	public function test_subscriber_gets_403_and_nothing_is_stored() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->nonce( 'perfcf_save_field' );
		$this->expectException( 'WPDieException' );
		try {
			Screen::process(
				array(
					'perfcf_action' => 'save',
					'type'          => 'text',
					'label'         => 'PO number',
					'location'      => 'order',
				)
			);
		} finally {
			$this->assertSame( array(), Store::fields() );
		}
	}

	public function test_bad_nonce_stores_nothing() {
		$_REQUEST['_wpnonce'] = 'nope';
		$this->expectException( 'WPDieException' );
		try {
			Screen::process(
				array(
					'perfcf_action' => 'save',
					'type'          => 'text',
					'label'         => 'PO number',
					'location'      => 'order',
				)
			);
		} finally {
			$this->assertSame( array(), Store::fields() );
		}
	}

	public function test_empty_state_and_privacy_line() {
		$out = $this->render();
		$this->assertStringContainsString( 'No added fields yet', $out );
		$this->assertStringContainsString( 'A field that asks for personal data needs a reason in your privacy policy.', $out );
	}

	public function test_valid_post_stores_the_field() {
		$this->nonce( 'perfcf_save_field' );
		$result = Screen::process(
			array(
				'perfcf_action' => 'save',
				'type'          => 'text',
				'label'         => 'PO number',
				'location'      => 'order',
				'required'      => '1',
			)
		);
		$this->assertArrayHasKey( 'redirect', $result );
		Store::flush();
		$this->assertSame( 'po_number', Store::fields()[0]['key'] );
		$this->assertTrue( Store::fields()[0]['required'] );
	}

	public function test_select_without_options_shows_error_and_keeps_input() {
		$this->nonce( 'perfcf_save_field' );
		$result = Screen::process(
			array(
				'perfcf_action' => 'save',
				'type'          => 'select',
				'label'         => 'Size <b>x</b>',
				'location'      => 'order',
				'options'       => '',
			)
		);
		$this->assertSame( array(), Store::fields() );
		$GLOBALS['perfcf_screen_state'] = $result;
		$out                            = $this->render();
		$this->assertStringContainsString( 'Add at least one option', $out );
		$this->assertStringContainsString( 'value="Size &lt;b&gt;x&lt;/b&gt;"', $out );
	}

	public function test_radio_with_options_is_stored() {
		$this->nonce( 'perfcf_save_field' );
		$result = Screen::process(
			array(
				'perfcf_action' => 'save',
				'type'          => 'radio',
				'label'         => 'Contact by',
				'location'      => 'order',
				'options'       => "Email\nPhone",
			)
		);
		$this->assertArrayHasKey( 'redirect', $result );
		Store::flush();
		$this->assertSame( 'radio', Store::fields()[0]['type'] );
		$this->assertSame( array( 'Email', 'Phone' ), Store::fields()[0]['options'] );
	}

	public function test_radio_without_options_shows_error_and_stores_nothing() {
		$this->nonce( 'perfcf_save_field' );
		$result = Screen::process(
			array(
				'perfcf_action' => 'save',
				'type'          => 'radio',
				'label'         => 'Contact by',
				'location'      => 'order',
				'options'       => '',
			)
		);
		$this->assertSame( array(), Store::fields() );
		$GLOBALS['perfcf_screen_state'] = $result;
		$this->assertStringContainsString( 'Add at least one option', $this->render() );
	}

	public function test_textarea_is_stored() {
		$this->nonce( 'perfcf_save_field' );
		$result = Screen::process(
			array(
				'perfcf_action' => 'save',
				'type'          => 'textarea',
				'label'         => 'Delivery note',
				'location'      => 'order',
			)
		);
		$this->assertArrayHasKey( 'redirect', $result );
		Store::flush();
		$this->assertSame( 'textarea', Store::fields()[0]['type'] );
	}

	public function test_form_offers_both_types_and_the_block_checkout_note() {
		$_GET['action'] = 'add';
		$out            = $this->render();
		$this->assertStringContainsString( '<option value="textarea"', $out );
		$this->assertStringContainsString( '<option value="radio"', $out );
		$this->assertStringContainsString( 'On the block checkout a radio is shown as a select, and a textarea as a one-line text field.', $out );
		$this->assertStringContainsString( 'For select and radio fields. One per line.', $out );
	}

	public function test_delete_records_the_key() {
		Store::save(
			array(
				'fields' => array( $this->field( 'po_number' ) ),
			)
		);
		$this->nonce( 'perfcf_delete_field' );
		$result = Screen::process(
			array(
				'perfcf_action' => 'delete',
				'key'           => 'po_number',
			)
		);
		$this->assertArrayHasKey( 'redirect', $result );
		Store::flush();
		$this->assertSame( array(), Store::fields() );
		$this->assertSame( array( 'po_number' ), Store::deleted_keys() );
	}

	public function test_at_the_limit_the_add_button_is_replaced_and_queries_stay_low() {
		global $wpdb;
		$fields = array();
		for ( $i = 1; $i <= Store::MAX_FIELDS; $i++ ) {
			$fields[] = $this->field( 'f' . $i );
		}
		Store::save( array( 'fields' => $fields ) );
		Store::flush();

		$before = $wpdb->num_queries;
		$out    = $this->render();
		$this->assertLessThanOrEqual( 25, $wpdb->num_queries - $before );
		$this->assertStringNotContainsString( 'Add field', $out );
		$this->assertStringContainsString( 'the limit', $out );
	}

	public function test_keep_data_is_stored_with_autoload_off() {
		global $wpdb;
		$this->nonce( 'perfcf_save_settings' );
		Screen::process(
			array(
				'perfcf_action' => 'settings',
				'keep_data'     => '1',
			)
		);
		$this->assertSame( '1', get_option( Screen::KEEP_DATA ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored autoload flag.
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Screen::KEEP_DATA ) );
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}
}
