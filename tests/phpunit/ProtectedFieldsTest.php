<?php
/**
 * Tests for the protected fields list.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use Performant\CheckoutFields\Fields\ProtectedFields;
use WP_UnitTestCase;

/**
 * Covers Fields\ProtectedFields.
 */
class ProtectedFieldsTest extends WP_UnitTestCase {

	public function test_the_eight_defaults() {
		$this->assertEqualsCanonicalizing(
			array( 'country', 'state', 'postcode', 'city', 'address_1', 'email', 'first_name', 'last_name' ),
			ProtectedFields::all()
		);
		$this->assertFalse( ProtectedFields::is_protected( 'phone' ) );
	}

	public function test_a_filter_can_add() {
		$add = static function ( $names ) {
			$names[] = 'phone';
			return $names;
		};
		add_filter( 'perfcf_protected_fields', $add );
		$this->assertTrue( ProtectedFields::is_protected( 'phone' ) );
		$this->assertCount( 9, ProtectedFields::all() );
		remove_filter( 'perfcf_protected_fields', $add );
	}

	public function test_a_filter_cannot_remove() {
		$empty = '__return_empty_array';
		add_filter( 'perfcf_protected_fields', $empty );
		$this->assertCount( 8, ProtectedFields::all() );
		$this->assertTrue( ProtectedFields::is_protected( 'country' ) );
		remove_filter( 'perfcf_protected_fields', $empty );
	}

	public function test_reason_is_a_line() {
		$this->assertNotSame( '', ProtectedFields::reason() );
	}
}
