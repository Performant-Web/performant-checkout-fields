<?php
/**
 * Contract tests: what WooCommerce does with a checkout request that omits a required added field, as SPEC §15 item 2 records it.
 *
 * An express button (Apple Pay, Google Pay, PayPal) takes the order without showing our fields. These pin WooCommerce's
 * behaviour, not ours. Test fields use the id namespace perfcf-test/, never perfcf/. Skipped when WooCommerce is not loaded.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use ReflectionMethod;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * One test method per fact in SPEC §15 item 2.
 */
class ExpressContractTest extends WP_UnitTestCase {

	private const BLOCK_ID   = 'perfcf-test/express';
	private const CLASSIC_ID = 'perfcf_test_express';

	/**
	 * Skip unless WooCommerce's block checkout services are loaded.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! class_exists( Package::class ) || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
	}

	/**
	 * Remove the block field and the $_POST values a test set.
	 */
	protected function tearDown(): void {
		Package::container()->get( CheckoutFields::class )->deregister_checkout_field( self::BLOCK_ID );
		$_POST = array();
		$this->set_rest_server( null );
		parent::tearDown();
	}

	/**
	 * Replace WordPress's REST server, so the Store API routes are registered fresh.
	 *
	 * @param WP_REST_Server|null $server The server.
	 */
	private function set_rest_server( ?WP_REST_Server $server ): void {
		$GLOBALS['wp_rest_server'] = $server; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's global.
	}

	/**
	 * Register the block test field.
	 *
	 * @param bool $required Whether the field is required.
	 */
	private function register_block_field( bool $required ): void {
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_ID,
				'label'    => 'Express test',
				'location' => 'order',
				'required' => $required,
			)
		);
	}

	/**
	 * POST a Store API checkout request with the given additional fields, as an express button's request would be (no nonce, no cart).
	 *
	 * @param array $additional_fields The additional_fields parameter.
	 * @return \WP_REST_Response
	 */
	private function post_store_api_checkout( array $additional_fields ) {
		$server = new WP_REST_Server();
		$this->set_rest_server( $server );
		do_action( 'rest_api_init', $server ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.

		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'payment_method'    => 'bacs',
					'billing_address'   => array(
						'first_name' => 'Test',
						'last_name'  => 'Shopper',
						'address_1'  => '1 Test Street',
						'city'       => 'Testville',
						'postcode'   => '12345',
						'country'    => 'US',
						'state'      => 'CA',
						'email'      => 'shopper@example.com',
					),
					'additional_fields' => (object) $additional_fields,
				)
			)
		);
		return rest_do_request( $request );
	}

	/**
	 * Add a classic checkout field in the order group and return the validation errors for the current $_POST.
	 *
	 * @param bool $required Whether the field is required.
	 * @return \WP_Error
	 */
	private function classic_errors( bool $required ): \WP_Error {
		$add = static function ( $fields ) use ( $required ) {
			$fields['order'][ self::CLASSIC_ID ] = array(
				'label'    => 'Express test',
				'required' => $required,
				'type'     => 'text',
			);
			return $fields;
		};
		add_filter( 'woocommerce_checkout_fields', $add );

		$checkout = WC()->checkout();
		// WooCommerce builds the field list once; drop it so the filter above is applied.
		$fields = perfcf_accessible( new \ReflectionProperty( $checkout, 'fields' ) );
		$fields->setValue( $checkout, null );
		$data     = $checkout->get_posted_data();
		$errors   = new \WP_Error();
		$validate = perfcf_accessible( new ReflectionMethod( $checkout, 'validate_posted_data' ) );
		$validate->invokeArgs( $checkout, array( &$data, &$errors ) );

		remove_filter( 'woocommerce_checkout_fields', $add );
		return $errors;
	}

	/**
	 * Fact 1: the Store API refuses a checkout request that omits a registered required field: HTTP 400, rest_invalid_param, with the field's error inside.
	 */
	public function test_store_api_refuses_a_request_without_the_required_field(): void {
		$this->register_block_field( true );
		$response = $this->post_store_api_checkout( array() );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $data['code'] );
		$this->assertSame( 'rest_invalid_type', $data['data']['details']['additional_fields']['code'] );
	}

	/**
	 * Fact 2: classic checkout's validation refuses a posted form that omits a required field: a "<key>_required" error, which process_checkout() turns into an error notice.
	 */
	public function test_classic_validation_refuses_a_post_without_the_required_field(): void {
		$_POST  = array();
		$errors = $this->classic_errors( true );

		$this->assertContains( self::CLASSIC_ID . '_required', $errors->get_error_codes() );
		$this->assertNotContains( self::CLASSIC_ID . '_required', $this->classic_errors( false )->get_error_codes() );
	}

	/**
	 * Fact 3: the field's key being absent from the request is what tells an express request from a normal one. Block: absent is refused
	 * by the request schema, an empty value is not. Classic: get_posted_data() turns absent and empty into the same '', so only $_POST shows it.
	 */
	public function test_an_express_request_is_told_apart_by_the_field_key_being_absent(): void {
		$this->register_block_field( true );
		$absent = $this->post_store_api_checkout( array() )->get_data();
		$empty  = $this->post_store_api_checkout( array( self::BLOCK_ID => '' ) )->get_data();
		// Absent: refused by the request schema. Empty: passes it and is stopped only by the nonce check (the required check on an empty value, Checkout.php line 332, needs a cart; not tested).
		$this->assertSame( 'rest_invalid_param', $absent['code'] );
		$this->assertSame( 'rest_invalid_type', $absent['data']['details']['additional_fields']['code'] );
		$this->assertSame( 'woocommerce_rest_missing_nonce', $empty['code'] );

		$add = static function ( $fields ) {
			$fields['order'][ self::CLASSIC_ID ] = array(
				'label'    => 'Express test',
				'required' => true,
				'type'     => 'text',
			);
			return $fields;
		};
		add_filter( 'woocommerce_checkout_fields', $add );

		$fields = perfcf_accessible( new \ReflectionProperty( WC()->checkout(), 'fields' ) );
		$fields->setValue( WC()->checkout(), null );

		$_POST         = array();
		$absent_posted = WC()->checkout()->get_posted_data();
		$absent_key    = array_key_exists( self::CLASSIC_ID, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- a test.
		$_POST         = array( self::CLASSIC_ID => '' );
		$empty_posted  = WC()->checkout()->get_posted_data();
		$empty_key     = array_key_exists( self::CLASSIC_ID, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- a test.
		remove_filter( 'woocommerce_checkout_fields', $add );

		$this->assertSame( $absent_posted[ self::CLASSIC_ID ], $empty_posted[ self::CLASSIC_ID ] );
		$this->assertFalse( $absent_key );
		$this->assertTrue( $empty_key );
	}
}
