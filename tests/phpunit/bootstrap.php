<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\CheckoutFields
 */

$perfcf_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perfcf_tests_dir ) {
	$perfcf_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perfcf_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perfcf_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perfcf_tests_dir . '/includes/functions.php';
require_once __DIR__ . '/accessible.php';

// WooCommerce, when the site has it (bin/dev up with WOOCOMMERCE=on); its tests skip without it.
$perfcf_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perfcf_woocommerce ) {
		if ( file_exists( $perfcf_woocommerce ) ) {
			require $perfcf_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-checkout-fields-for-woocommerce.php';
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
// The HPOS order tables are created here too, not inside a test: the WordPress test case turns any CREATE TABLE
// run in a test into a TEMPORARY table, and MySQL can't read one temporary table twice in a query (HPOS's order
// query joins its address table to itself), so the tests would fail on MySQL 8.0 and 8.4 only.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require $perfcf_tests_dir . '/includes/bootstrap.php';

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
