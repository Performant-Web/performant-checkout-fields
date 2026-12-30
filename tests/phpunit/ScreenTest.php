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

	public function test_delete_with_wrong_nonce_stores_nothing() {
		Store::save( array( 'fields' => array( $this->field( 'po_number' ) ) ) );
		$before               = get_option( Store::OPTION );
		$_REQUEST['_wpnonce'] = 'nope';
		$this->expectException( 'WPDieException' );
		try {
			Screen::process(
				array(
					'perfcf_action' => 'delete',
					'key'           => 'po_number',
				)
			);
		} finally {
			$this->assertSame( $before, get_option( Store::OPTION ) );
			$this->assertSame( array(), Store::deleted_keys() );
		}
	}

	public function test_delete_with_missing_nonce_stores_nothing() {
		Store::save( array( 'fields' => array( $this->field( 'po_number' ) ) ) );
		$before = get_option( Store::OPTION );
		unset( $_REQUEST['_wpnonce'] );
		$this->expectException( 'WPDieException' );
		try {
			Screen::process(
				array(
					'perfcf_action' => 'delete',
					'key'           => 'po_number',
				)
			);
		} finally {
			$this->assertSame( $before, get_option( Store::OPTION ) );
			$this->assertSame( array(), Store::deleted_keys() );
		}
	}

	public function test_settings_with_wrong_nonce_keeps_the_stored_value() {
		update_option( Screen::KEEP_DATA, '0', false );
		$_REQUEST['_wpnonce'] = 'nope';
		$this->expectException( 'WPDieException' );
		try {
			Screen::process(
				array(
					'perfcf_action' => 'settings',
					'keep_data'     => '1',
				)
			);
		} finally {
			$this->assertSame( '0', get_option( Screen::KEEP_DATA ) );
		}
	}

	public function test_settings_with_missing_nonce_keeps_the_stored_value() {
		update_option( Screen::KEEP_DATA, '0', false );
		unset( $_REQUEST['_wpnonce'] );
		$this->expectException( 'WPDieException' );
		try {
			Screen::process(
				array(
					'perfcf_action' => 'settings',
					'keep_data'     => '1',
				)
			);
		} finally {
			$this->assertSame( '0', get_option( Screen::KEEP_DATA ) );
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

	private function save_post( array $extra ) {
		return Screen::process(
			array_merge(
				array(
					'perfcf_action' => 'save',
					'type'          => 'text',
					'label'         => 'Business name',
					'location'      => 'order',
				),
				$extra
			)
		);
	}

	public function test_condition_is_stored() {
		Store::save( array( 'fields' => array( $this->field( 'customer_type' ) ) ) );
		Store::flush();
		$this->nonce( 'perfcf_save_field' );
		$result = $this->save_post(
			array(
				'show'         => 'when',
				'condition_on' => '1',
				'condition'    => array(
					'field' => 'customer_type',
					'test'  => 'is',
					'value' => 'Business',
				),
			)
		);
		$this->assertArrayHasKey( 'redirect', $result );
		Store::flush();
		$this->assertSame( 'customer_type', Store::fields()[1]['condition']['field'] );
		$this->assertSame( 'Business', Store::fields()[1]['condition']['value'] );
	}

	public function test_own_key_as_condition_is_refused_and_input_kept() {
		Store::save( array( 'fields' => array( $this->field( 'biz' ), $this->field( 'other' ) ) ) );
		Store::flush();
		$this->nonce( 'perfcf_save_field' );
		$result = $this->save_post(
			array(
				'original_key' => 'biz',
				'key'          => 'biz',
				'show'         => 'when',
				'condition_on' => '1',
				'condition'    => array(
					'field' => 'biz',
					'test'  => 'is',
					'value' => 'Kept value',
				),
			)
		);
		$this->assertArrayNotHasKey( 'redirect', $result );
		$this->assertStringContainsString( 'Choose a field that is always shown', $result['error'] );
		$GLOBALS['perfcf_screen_state'] = $result;
		$out                            = $this->render();
		$this->assertStringContainsString( 'value="Kept value"', $out );
		$this->assertStringContainsString( 'name="show" value="when"  checked=\'checked\'', $out );
	}

	public function test_rule_save_without_capability_or_nonce_stores_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->nonce( 'perfcf_save_field' );
		try {
			$this->save_post( array( 'show' => 'when' ) );
			$this->fail( 'Expected a 403.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( array(), Store::fields() );
		}
	}

	public function test_form_with_one_field_says_add_another_field_first() {
		Store::save( array( 'fields' => array( $this->field( 'only' ) ) ) );
		Store::flush();
		$_GET['action'] = 'edit';
		$_GET['key']    = 'only';
		$out            = $this->render();
		$this->assertStringContainsString( 'Add another field first', $out );
		$this->assertStringNotContainsString( 'name="condition[field]"', $out );
		$this->assertStringContainsString( 'On the block checkout this field is always shown and never required', $out );
	}

	public function test_edit_form_of_an_enforced_rule_has_no_block_note() {
		$ruled              = $this->field( 'ruled' );
		$ruled['condition'] = array(
			'field' => 'plain',
			'test'  => 'any',
			'value' => '',
		);
		Store::save( array( 'fields' => array( $this->field( 'plain' ), $ruled ) ) );
		Store::flush();
		$_GET['action'] = 'edit';
		$_GET['key']    = 'ruled';
		$this->assertStringNotContainsString( 'On the block checkout this field is always shown', $this->render() );
	}

	public function test_edit_form_of_a_rule_with_an_unpinned_kind_has_the_block_note() {
		$ruled         = $this->field( 'ruled' );
		$ruled['cart'] = array(
			'products'   => array(),
			'categories' => array( 5 ),
		);
		Store::save( array( 'fields' => array( $ruled ) ) );
		Store::flush();
		$_GET['action'] = 'edit';
		$_GET['key']    = 'ruled';
		$this->assertStringContainsString( 'On the block checkout this field is always shown and never required', $this->render() );
	}

	public function test_add_form_has_the_block_note_while_a_rule_kind_is_unpinned() {
		Store::save( array( 'fields' => array( $this->field( 'plain' ) ) ) );
		Store::flush();
		$_GET['action'] = 'add';
		$this->assertStringContainsString( 'On the block checkout this field is always shown and never required', $this->render() );
	}

	public function test_field_select_lists_only_fields_without_a_rule() {
		$ruled              = $this->field( 'ruled' );
		$ruled['condition'] = array(
			'field' => 'plain',
			'test'  => 'any',
			'value' => '',
		);
		Store::save( array( 'fields' => array( $this->field( 'plain' ), $ruled ) ) );
		Store::flush();
		$_GET['action'] = 'add';
		$out            = $this->render();
		$this->assertStringContainsString( 'name="condition[field]"', $out );
		$this->assertStringContainsString( '<option value="plain"', $out );
		$this->assertStringNotContainsString( '<option value="ruled"', $out );
		$this->assertStringContainsString( 'wc-product-search', $out );
	}

	public function test_list_notes_for_deleted_condition_field_and_emptied_cart_rule() {
		$gone              = $this->field( 'gone' );
		$gone['condition'] = array(
			'field' => 'missing',
			'test'  => 'any',
			'value' => '',
		);
		$empty             = $this->field( 'empty' );
		$empty['cart']     = array(
			'products'   => array(),
			'categories' => array(),
		);
		Store::save( array( 'fields' => array( $gone, $empty ) ) );
		Store::flush();
		$out = $this->render();
		$this->assertStringContainsString( 'Its condition&#039;s field was deleted', $out );
		$this->assertStringContainsString( 'All products and categories of its rule were deleted, so it is always shown.', $out );
		Store::flush();
		$this->assertSame( 'missing', Store::fields()[0]['condition']['field'] );
	}

	public function test_enhanced_select_is_enqueued_on_our_screen_only() {
		wp_register_script( 'wc-enhanced-select', 'https://example.test/e.js', array(), '1', true );
		wp_register_style( 'woocommerce_admin_styles', 'https://example.test/e.css', array(), '1' );
		set_current_screen( 'dashboard' );
		Screen::add_menu();
		Screen::enqueue( 'edit.php' );
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'wc-enhanced-select', 'enqueued' ) );
		Screen::enqueue( Screen::hook() );
		$this->assertTrue( wp_script_is( 'wc-enhanced-select', 'enqueued' ) );
	}

	public function test_thirty_fields_with_twenty_products_stay_within_the_query_budget() {
		global $wpdb;
		update_option( 'woocommerce_checkout_page_id', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$ids    = self::factory()->post->create_many( 20, array( 'post_type' => 'product' ) );
		$fields = array();
		for ( $i = 1; $i <= 30; $i++ ) {
			$fields[] = $this->field( 'f' . $i );
		}
		$fields[0]['cart'] = array(
			'products'   => $ids,
			'categories' => array(),
		);
		Store::save( array( 'fields' => $fields ) );
		Store::flush();
		$_GET['action'] = 'edit';
		$_GET['key']    = 'f1';
		$before         = $wpdb->num_queries;
		$out            = $this->render();
		$this->assertLessThanOrEqual( 25, $wpdb->num_queries - $before );
		$this->assertStringContainsString( '<option value="' . $ids[0] . '"', $out );
	}
}
