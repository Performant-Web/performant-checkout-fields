<?php
/**
 * The WooCommerce requirement and the upgrade routine (SPEC §14). Uninstall is uninstall.php.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields;

use Performant\CheckoutFields\Fields\Store;

/**
 * Decides whether our components run, and brings stored data up to the current version.
 */
final class Lifecycle {

	/**
	 * Lowest WooCommerce we run on; the same as the plugin header's `WC requires at least`.
	 */
	const MIN_WC = '11.2';

	/**
	 * Migrations, `version => callable( array $option ): array`. Each brings the raw option up to its version.
	 * Version 1 is the first shape, so there are none yet.
	 *
	 * @var array<int, callable>
	 */
	private static $migrations = array();

	/**
	 * Test seam: a WooCommerce version to use instead of WC_VERSION; '' means not loaded.
	 *
	 * @var string|null
	 */
	private static $wc_version = null;

	/**
	 * The WooCommerce version in use; '' when it is not loaded.
	 *
	 * @return string
	 */
	public static function wc_version(): string {
		return self::$wc_version ?? ( defined( 'WC_VERSION' ) ? (string) WC_VERSION : '' );
	}

	/**
	 * Whether WooCommerce is loaded and new enough for our components to run.
	 *
	 * @param string|null $wc_version WooCommerce version; defaults to the running one. '' means not loaded.
	 * @return bool
	 */
	public static function woocommerce_ready( ?string $wc_version = null ): bool {
		if ( null === $wc_version ) {
			$wc_version = self::wc_version();
		}
		if ( '' === $wc_version ) {
			return false;
		}
		// A pre-release of a version counts as that version, as in Requirements.
		$release = (string) preg_replace( '/-.*$/', '', $wc_version );
		return version_compare( $release, self::MIN_WC, '>=' );
	}

	/**
	 * Runs the migrations above the stored version, in version order, then saves the current version.
	 * Nothing happens when nothing is stored, or it is already current, so a second run changes nothing.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = Store::stored_version();
		if ( null === $stored || $stored >= Store::VERSION ) {
			return;
		}

		$data       = get_option( Store::OPTION, array() );
		$data       = is_array( $data ) ? $data : array();
		$migrations = self::$migrations;
		ksort( $migrations );
		foreach ( $migrations as $version => $migration ) {
			if ( $version > $stored && $version <= Store::VERSION ) {
				$data = (array) call_user_func( $migration, $data );
			}
		}

		Store::flush();
		Store::save( $data );
	}

	/**
	 * Test seam: replaces the migration list.
	 *
	 * @internal
	 * @param array<int, callable> $migrations Migrations, `version => callable`.
	 * @return void
	 */
	public static function set_migrations( array $migrations ) {
		self::$migrations = $migrations;
	}

	/**
	 * Test seam: pretends WooCommerce runs this version ('' for not loaded; null to stop pretending).
	 *
	 * @internal
	 * @param string|null $wc_version WooCommerce version.
	 * @return void
	 */
	public static function override_wc_version( ?string $wc_version ) {
		self::$wc_version = $wc_version;
	}
}
