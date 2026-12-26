<?php
/**
 * Tests for the diagnostics block.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Health\Diagnostics;
use WP_UnitTestCase;

/**
 * Covers Health\Diagnostics (CORE C8).
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$field = static function ( $key, $label ) {
			return array(
				'key'         => $key,
				'type'        => 'text',
				'label'       => $label,
				'location'    => 'order',
				'required'    => 'po_number' === $key,
				'placeholder' => 'Secret placeholder',
				'options'     => array(),
			);
		};
		update_option(
			Store::OPTION,
			array(
				'fields' => array( $field( 'po_number', 'Purchase order label' ), $field( 'gift_note', 'Gift note label' ) ),
				'core'   => array(
					'company' => array(
						'state'       => 'hidden',
						'label'       => '',
						'placeholder' => '',
					),
				),
			),
			true
		);
		Store::flush();
		$this->page( '[woocommerce_checkout]' );
	}

	public function tear_down() {
		delete_option( Store::OPTION );
		Store::flush();
		parent::tear_down();
	}

	private function page( $content ) {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $content,
			)
		);
		update_option( 'woocommerce_checkout_page_id', $id );
	}

	public function test_text_has_versions_fields_and_core_state() {
		$text = Diagnostics::text();
		$this->assertStringContainsString( 'WordPress: ' . get_bloginfo( 'version' ), $text );
		$this->assertStringContainsString( 'PHP: ' . PHP_VERSION, $text );
		$this->assertStringContainsString( 'WooCommerce: ', $text );
		$this->assertStringContainsString( 'database: ', $text );
		$this->assertStringContainsString( 'web server: ', $text );
		$this->assertStringContainsString( 'HPOS: ', $text );
		$this->assertStringContainsString( 'checkout type: shortcode', $text );
		$this->assertStringContainsString( 'added field: po_number, text, order, required', $text );
		$this->assertStringContainsString( 'added field: gift_note, text, order, optional', $text );
		$this->assertStringContainsString( 'company: hidden', $text );
	}

	public function test_checkout_type_block() {
		$this->page( '<!-- wp:woocommerce/checkout --><div></div><!-- /wp:woocommerce/checkout -->' );
		$this->assertStringContainsString( 'checkout type: block', Diagnostics::text() );
	}

	public function test_checkout_type_neither() {
		$this->page( 'Nothing here' );
		$this->assertStringContainsString( 'checkout type: neither', Diagnostics::text() );
	}

	public function test_no_labels_placeholders_email_or_paths() {
		$text = Diagnostics::text();
		$this->assertStringNotContainsString( 'Purchase order', $text );
		$this->assertStringNotContainsString( 'Gift note', $text );
		$this->assertStringNotContainsString( 'Secret placeholder', $text );
		$this->assertStringNotContainsString( get_option( 'admin_email' ), $text );
		$this->assertStringNotContainsString( ABSPATH, $text );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertStringContainsString( 'home: ' . wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . $host . "\n", $text );
	}

	public function test_site_health_info_section_has_the_same_facts() {
		$info = Diagnostics::add_section( array() );
		$this->assertArrayHasKey( 'performant-checkout-fields', $info );
		$flat = wp_json_encode( $info['performant-checkout-fields']['fields'] );
		$this->assertStringContainsString( 'checkout type', $flat );
		$this->assertStringContainsString( 'shortcode', $flat );
		$this->assertStringContainsString( 'po_number, text, order, required', $flat );
		$this->assertStringContainsString( 'hidden', $flat );
		$this->assertSame( 'Performant Checkout Fields', $info['performant-checkout-fields']['label'] );
	}
}
