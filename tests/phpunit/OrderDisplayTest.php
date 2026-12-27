<?php
/**
 * Tests for the order values display.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Orders\Display;
use WC_Order;
use WP_UnitTestCase;

/**
 * Covers Orders\Display (SPEC F8, §6 item 6).
 */
class OrderDisplayTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		Store::save( array( 'fields' => array() ) );
		Store::flush();
	}

	public function tear_down() {
		remove_all_filters( 'perfcf_order_values' );
		delete_option( Store::OPTION );
		Store::flush();
		unset( $GLOBALS['wp_meta_boxes'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- test reset.
		parent::tear_down();
	}

	public function test_box_is_listed_and_prints_value_with_hpos_on_and_off() {
		// The test database has no HPOS tables, so the order is made first; the toggle only changes the screen id.
		$order = $this->order( 'PO number', '12' );
		foreach ( array( true, false ) as $hpos ) {
			$toggle = fn() => $hpos ? 'yes' : 'no';
			add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $toggle );
			$screen = wc_get_page_screen_id( 'shop-order' );
			// The admin menu isn't built in tests, so HPOS's id may carry the admin_page_ prefix.
			$this->assertSame( $hpos ? 'wc-orders' : 'shop_order', preg_replace( '/^(woocommerce|admin)_page_/', '', $screen ) );
			$GLOBALS['wp_meta_boxes'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- test reset.

			Display::add_meta_box( '', $order );

			$this->assertSame( 'Checkout fields', $GLOBALS['wp_meta_boxes'][ $screen ]['side']['default'][ Display::BOX_ID ]['title'] );
			ob_start();
			Display::render_meta_box( $order );
			$html = ob_get_clean();
			$this->assertStringContainsString( 'PO number', $html );
			$this->assertStringContainsString( '12', $html );
			remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $toggle );
		}
	}

	public function test_values_are_escaped_everywhere() {
		$order = $this->order( 'PO number', '<b>x</b>' );
		ob_start();
		Display::render_meta_box( $order );
		Display::email( $order, false, false );
		Display::order_details( $order );
		$html = ob_get_clean();
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_textarea_line_breaks_are_kept_and_still_escaped_in_html() {
		$order = $this->order( 'Note', "line one\n<b>two</b>" );
		ob_start();
		Display::render_meta_box( $order );
		Display::email( $order, false, false );
		Display::order_details( $order );
		$html = ob_get_clean();

		$this->assertSame( 3, substr_count( $html, "line one<br />\n&lt;b&gt;two&lt;/b&gt;" ), 'Order box, HTML email and order details each keep the break.' );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_textarea_line_breaks_stay_plain_text_in_plain_text_email() {
		$order = $this->order( 'Note', "line one\n<b>two</b>" );
		ob_start();
		Display::email( $order, false, true );
		$text = ob_get_clean();

		$this->assertStringContainsString( "Note: line one\ntwo", $text );
		$this->assertStringNotContainsString( '<br', $text );
	}

	public function test_plain_text_email_has_label_and_value_without_tags() {
		$order = $this->order( 'PO number', '12' );
		ob_start();
		Display::email( $order, false, true );
		$text = ob_get_clean();
		$this->assertStringContainsString( 'PO number: 12', $text );
		$this->assertSame( trim( $text ), wp_strip_all_tags( $text ) );
	}

	public function test_order_without_values_prints_nothing() {
		$order = new WC_Order();
		$order->save();
		ob_start();
		Display::render_meta_box( $order );
		Display::email( $order, false, false );
		Display::email( $order, false, true );
		Display::order_details( $order );
		$this->assertSame( '', ob_get_clean() );
		unset( $GLOBALS['wp_meta_boxes'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- test reset.
		Display::add_meta_box( '', $order );
		$this->assertEmpty( $GLOBALS['wp_meta_boxes'] ?? array() );
	}

	public function test_box_shows_not_collected_for_a_field_an_express_order_left_out() {
		$order = new WC_Order();
		$order->update_meta_data( '_perfcf_labels', array( 'po_number' => 'PO number' ) );
		$order->update_meta_data( '_perfcf_not_collected', array( 'po_number' ) );
		$order->save();
		$order = wc_get_order( $order->get_id() );

		$GLOBALS['wp_meta_boxes'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- test reset.
		Display::add_meta_box( '', $order );
		ob_start();
		Display::render_meta_box( $order );
		$html = ob_get_clean();

		$this->assertSame( 'Checkout fields', $GLOBALS['wp_meta_boxes'][ wc_get_page_screen_id( 'shop-order' ) ]['side']['default'][ Display::BOX_ID ]['title'] );
		$this->assertStringContainsString( '<dt><strong>PO number</strong></dt><dd>Not collected</dd>', $html );
		$this->assertSame( array(), perfcf_get_order_values( $order ), 'The public values list holds only values the shopper gave.' );
	}

	private function order( $label, $value ) {
		$order = new WC_Order();
		$order->update_meta_data( '_perfcf_po_number', $value );
		$order->update_meta_data( '_perfcf_labels', array( 'po_number' => $label ) );
		$order->save();
		return wc_get_order( $order->get_id() );
	}
}
