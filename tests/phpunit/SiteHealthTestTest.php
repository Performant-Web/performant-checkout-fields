<?php
/**
 * Tests for the Site Health test.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Health\SiteHealthTest;
use Performant\CheckoutFields\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Health\SiteHealthTest (SPEC F10, §11).
 */
class SiteHealthTestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		delete_option( Store::OPTION );
		update_option( 'woocommerce_checkout_company_field', 'optional' );
		Store::flush();
		// A fresh instance: WooCommerce's own keeps the address fields from its first read.
		WC()->countries = new \WC_Countries();
		$this->page( '[woocommerce_checkout]' );
	}

	public function tear_down() {
		Lifecycle::override_wc_version( null );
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

	private function store( array $data ) {
		update_option( Store::OPTION, $data, true );
		Store::flush();
	}

	private function added() {
		return array(
			array(
				'key'         => 'po_number',
				'type'        => 'text',
				'label'       => 'PO number',
				'location'    => 'order',
				'required'    => false,
				'placeholder' => '',
				'options'     => array(),
			),
		);
	}

	private function company_hidden() {
		return array(
			'core' => array(
				'company' => array(
					'state'       => 'hidden',
					'label'       => '',
					'placeholder' => '',
				),
			),
		);
	}

	private function codes() {
		return array_column( SiteHealthTest::problems(), 'code' );
	}

	public function test_nothing_wrong_is_good() {
		$result = SiteHealthTest::result();
		$this->assertSame( 'good', $result['status'] );
		$this->assertSame( 'Checkout fields are working', $result['label'] );
	}

	public function test_registers_a_direct_test() {
		$tests = SiteHealthTest::add_test( array() );
		$this->assertSame( array( SiteHealthTest::class, 'result' ), $tests['direct']['perfcf_checkout_fields']['test'] );
	}

	public function test_old_woocommerce_is_recommended_with_both_versions() {
		Lifecycle::override_wc_version( '10.0' );
		$result = SiteHealthTest::result();
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '10.0', $result['label'] );
		$this->assertStringContainsString( '11.2', $result['label'] );
		$this->assertStringContainsString( SiteHealthTest::GUIDE_URL, $result['actions'] );
	}

	public function test_added_fields_without_a_checkout_on_the_page() {
		$this->store( array( 'fields' => $this->added() ) );
		$this->page( '<p>Hello</p>' );
		$result = SiteHealthTest::result();
		$this->assertSame( array( 'no_checkout_page' ), $this->codes() );
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( SiteHealthTest::GUIDE_URL, $result['actions'] );
	}

	public function test_the_shortcode_or_the_block_is_fine() {
		$this->store( array( 'fields' => $this->added() ) );
		$this->page( '[woocommerce_checkout]' );
		$this->assertSame( 'good', SiteHealthTest::result()['status'] );
		$this->page( '<!-- wp:woocommerce/checkout --><div></div><!-- /wp:woocommerce/checkout -->' );
		$this->assertSame( 'good', SiteHealthTest::result()['status'] );
	}

	public function test_no_added_fields_means_the_page_is_not_checked() {
		$this->page( '<p>Hello</p>' );
		$this->assertSame( 'good', SiteHealthTest::result()['status'] );
	}

	public function test_another_callback_changing_a_field_we_hide_is_named() {
		$this->store( $this->company_hidden() );
		$unset = static function ( $fields ) {
			unset( $fields['billing']['billing_company'] );
			return $fields;
		};
		add_filter( 'woocommerce_checkout_fields', $unset );
		$problems = SiteHealthTest::problems();
		$result   = SiteHealthTest::result();
		remove_filter( 'woocommerce_checkout_fields', $unset );

		$this->assertCount( 1, $problems );
		$this->assertSame( 'field_conflict', $problems[0]['code'] );
		$this->assertStringContainsString( 'billing_company', $problems[0]['message'] );
		// The callback lives in this plugin's tests folder, so it is named after the plugin.
		$this->assertStringContainsString( 'Performant Checkout Fields for WooCommerce also changes billing_company; our setting may not apply.', $problems[0]['message'] );
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( SiteHealthTest::GUIDE_URL, $result['actions'] );
	}

	public function test_our_callback_alone_is_good() {
		$this->store( $this->company_hidden() );
		$this->assertSame( 'good', SiteHealthTest::result()['status'] );
	}

	public function test_a_callback_leaving_our_fields_alone_is_good() {
		$this->store( $this->company_hidden() );
		$other = static function ( $fields ) {
			unset( $fields['billing']['billing_phone'] );
			return $fields;
		};
		add_filter( 'woocommerce_checkout_fields', $other );
		$status = SiteHealthTest::result()['status'];
		remove_filter( 'woocommerce_checkout_fields', $other );
		$this->assertSame( 'good', $status );
	}
}
