<?php
/**
 * Keeps the messages quoted in readme.txt in step with the code.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Covers readme.txt: every message the screen or checkout shows is quoted verbatim.
 */
class ReadmeTest extends WP_UnitTestCase {

	/**
	 * Pairs of [ the string as the code has it, the same string as readme.txt quotes it ].
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function messages() {
		return array(
			array( 'Add a label.', 'Add a label.' ),
			array( 'Choose a field type.', 'Choose a field type.' ),
			array( 'Choose where the field goes.', 'Choose where the field goes.' ),
			array( 'Add at least one option', 'Add at least one option' ),
			array( 'Use lower-case letters, numbers and underscores for the key, starting with a letter.', 'Use lower-case letters, numbers and underscores for the key, starting with a letter.' ),
			array( 'The key %1$s is already used by the field %2$s.', 'The key <key> is already used by the field <field>.' ),
			array( 'WooCommerce uses the key %s.', 'WooCommerce uses the key <key>.' ),
			array( 'Another plugin uses the key %s.', 'Another plugin uses the key <key>.' ),
			array( 'You have %d fields, the limit. Delete one to add another.', 'You have <number> fields, the limit. Delete one to add another.' ),
			array( 'WooCommerce, payment gateways or tax calculation need this field.', 'WooCommerce, payment gateways or tax calculation need this field.' ),
			array( '%s is a required field.', '<label> is a required field.' ),
			array( '%s is too long. Use 1,000 characters or fewer.', '<label> is too long. Use 1,000 characters or fewer.' ),
			array( '%s: choose one of the options.', '<label>: choose one of the options.' ),
			array( '%s: enter a date as YYYY-MM-DD.', '<label>: enter a date as YYYY-MM-DD.' ),
			array( 'Choose a field that is always shown', 'Choose a field that is always shown' ),
			array( 'Add another field first', 'Add another field first' ),
			array( "Its condition's field was deleted", "Its condition's field was deleted" ),
			array( 'Choose at least one product or category.', 'Choose at least one product or category.' ),
			array( 'You can choose up to %d products and categories. Remove one to add another.', 'You can choose up to 20 products and categories. Remove one to add another.' ),
			array( 'Choose a field, or products or categories, or pick Always.', 'Choose a field, or products or categories, or pick Always.' ),
			array( 'Other fields are shown only when this one has a value, so it must always be shown.', 'Other fields are shown only when this one has a value, so it must always be shown.' ),
			array( 'All products and categories of its rule were deleted, so it is always shown.', 'All products and categories of its rule were deleted, so it is always shown.' ),
		);
	}

	/**
	 * Every message the code can show: the code's form is in src/, the readme's form is in readme.txt.
	 *
	 * @dataProvider messages
	 * @param string $code   The string as the code has it, with its placeholders.
	 * @param string $readme The same string as readme.txt quotes it.
	 */
	public function test_message_is_in_the_code_and_quoted_in_the_readme( $code, $readme ) {
		$this->assertStringContainsString( $code, self::source(), 'Not found in src/: ' . $code );
		$this->assertStringContainsString( $readme, self::readme(), 'Not quoted in readme.txt: ' . $readme );
	}

	public function test_the_developer_filters_are_named_in_the_readme() {
		$this->assertStringContainsString( 'perfcf_protected_fields', self::readme() );
		$this->assertStringContainsString( 'perfcf_field_args', self::readme() );
		$this->assertStringContainsString( 'perfcf_field_applies', self::readme() );
	}

	/**
	 * WordPress.org reads these two requirements from the readme; WordPress reads them from the plugin header.
	 * A mismatch means one of them is out of date.
	 */
	public function test_requires_headers_match_the_plugin_header() {
		foreach ( array( 'Requires at least', 'Requires PHP' ) as $header ) {
			$this->assertSame( self::header( PERFCF_DIR . '/performant-checkout-fields-for-woocommerce.php', $header ), self::header( PERFCF_DIR . '/readme.txt', $header ), "$header differs from the plugin header." );
		}
	}

	/**
	 * WooCommerce reads the WC headers from the plugin header, and the readme parser ignores them.
	 */
	public function test_the_wc_headers_are_only_in_the_plugin_header() {
		$this->assertStringNotContainsString( 'WC requires at least', self::readme() );
		$this->assertStringNotContainsString( 'WC tested up to', self::readme() );
	}

	/**
	 * Each numbered caption under == Screenshots == needs its .wordpress-org/screenshot-<n>.png, and each image needs its caption.
	 */
	public function test_every_numbered_caption_has_a_screenshot_file() {
		$captions = self::screenshot_captions();
		$this->assertNotEmpty( $captions, 'No numbered captions under == Screenshots == in readme.txt.' );
		foreach ( array_keys( $captions ) as $number ) {
			$this->assertFileExists( PERFCF_DIR . "/.wordpress-org/screenshot-$number.png", "Caption $number has no image." );
		}
	}

	public function test_every_screenshot_file_has_a_numbered_caption() {
		$captions = self::screenshot_captions();
		foreach ( glob( PERFCF_DIR . '/.wordpress-org/screenshot-*.png' ) as $file ) {
			$number = (int) preg_replace( '/^.*screenshot-(\d+)\.png$/', '$1', $file );
			$this->assertArrayHasKey( $number, $captions, basename( $file ) . ' has no caption under == Screenshots ==.' );
		}
	}

	/**
	 * The plugin page shows every image at one size: a 1280 x 900 viewport capture, never a full page.
	 */
	public function test_every_screenshot_is_1280_by_900() {
		$files = glob( PERFCF_DIR . '/.wordpress-org/screenshot-*.png' );
		$this->assertNotEmpty( $files, 'No screenshots in .wordpress-org/.' );
		foreach ( $files as $file ) {
			$size = getimagesize( $file );
			$this->assertSame( array( 1280, 900 ), array( $size[0], $size[1] ), basename( $file ) . ' is not 1280x900.' );
		}
	}

	/**
	 * The numbered captions under == Screenshots ==, keyed by number.
	 *
	 * @return array<int, string>
	 */
	private static function screenshot_captions() {
		$section = explode( '== Screenshots ==', self::readme() )[1] ?? '';
		$section = explode( "\n== ", $section )[0];

		$captions = array();
		if ( preg_match_all( '/^(\d+)\.\s+(.+)$/m', $section, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$captions[ (int) $match[1] ] = trim( $match[2] );
			}
		}
		return $captions;
	}

	public function test_the_readme_no_longer_says_in_development_in_the_description() {
		$description = explode( '== Frequently Asked Questions ==', self::readme() )[0];
		$this->assertStringNotContainsString( 'not yet released', $description );
	}

	public function test_the_0_1_0_changelog_has_no_placeholder() {
		$entry = self::changelog_entry( '0.1.0' );
		$this->assertNotSame( '', $entry, 'No = 0.1.0 = entry in the changelog.' );
		$this->assertStringNotContainsString( 'In development', $entry );
	}

	/**
	 * The changelog is read by owners and shoppers: no issue numbers, option or class names, or batch sizes.
	 */
	public function test_the_0_1_0_changelog_is_in_customer_words() {
		$entry = self::changelog_entry( '0.1.0' );
		$this->assertNotSame( '', $entry, 'No = 0.1.0 = entry in the changelog.' );
		$this->assertDoesNotMatchRegularExpression( '/#\d+|perfcf_|Performant\\\\|order meta|\b500\b/', $entry );
	}

	/**
	 * The bullets under one version's heading in the changelog, or '' when there is none.
	 *
	 * @param string $version The version, such as 0.1.0.
	 * @return string
	 */
	private static function changelog_entry( $version ) {
		$changelog = explode( '== Changelog ==', self::readme() )[1] ?? '';
		$parts     = explode( "= $version =", $changelog );
		return isset( $parts[1] ) ? explode( "\n= ", $parts[1] )[0] : '';
	}

	/**
	 * The text of every PHP file under src/, concatenated.
	 *
	 * @return string
	 */
	private static function source() {
		$text  = '';
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( PERFCF_DIR . '/src', RecursiveDirectoryIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$text .= (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			}
		}
		return $text;
	}

	/**
	 * The value of one header line in a plugin file or readme.txt, or '' when absent.
	 *
	 * @param string $path   The file to read.
	 * @param string $header The header's name, such as Requires PHP.
	 * @return string
	 */
	private static function header( $path, $header ) {
		$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return preg_match( '/^[ \t*]*' . preg_quote( $header, '/' ) . ':[ \t]*(.+?)\s*$/m', $text, $match ) ? $match[1] : '';
	}

	/**
	 * The readme.txt text.
	 *
	 * @return string
	 */
	private static function readme() {
		return (string) file_get_contents( PERFCF_DIR . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}
}
