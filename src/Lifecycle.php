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
	 * Orders per uninstall batch (SPEC §10).
	 */
	const UNINSTALL_BATCH = 500;

	/**
	 * Test seam: migrations to use instead of migrations(); null uses them.
	 *
	 * @var array<int, callable>|null
	 */
	private static $migrations = null;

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
		$migrations = self::$migrations ?? self::migrations();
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
	 * Migrations, `version => callable( array $option ): array`. Each brings the raw option up to its version.
	 * Version 1 is the first shape.
	 *
	 * @return array<int, callable>
	 */
	private static function migrations(): array {
		return array(
			2 => array( self::class, 'record_variable_products' ),
		);
	}

	/**
	 * Version 2: each cart rule records its variable products (SPEC F15), read once here so checkout reads none.
	 *
	 * @param array<mixed> $data The raw option.
	 * @return array<mixed>
	 */
	public static function record_variable_products( array $data ): array {
		foreach ( isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array() as $index => $field ) {
			if ( is_array( $field ) && isset( $field['cart'] ) && is_array( $field['cart'] ) ) {
				$data['fields'][ $index ]['cart'] = Fields\Definition::with_variable( $field['cart'] );
			}
		}
		return $data;
	}

	/**
	 * Removes our order meta from every order of the current site, 500 orders at a time (SPEC §14, §10).
	 * Called by uninstall.php when WooCommerce is loaded; "Keep data" is checked there.
	 * Goes through the order object, so HPOS with sync on updates both tables.
	 *
	 * @return int The number of orders changed.
	 */
	public static function delete_order_meta(): int {
		$changed = 0;
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $changed;
		}
		do {
			// Every order we wrote has the labels row, and it goes with the rest, so the next batch starts afresh.
			$orders = wc_get_orders(
				array(
					'limit'        => self::UNINSTALL_BATCH,
					'orderby'      => 'ID',
					'order'        => 'ASC',
					'meta_key'     => '_perfcf_labels', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Uninstall only, batched.
					'meta_compare' => 'EXISTS',
					'type'         => 'shop_order',
				)
			);

			$in_batch = 0;
			foreach ( is_array( $orders ) ? $orders : array() as $order ) {
				if ( is_object( $order ) && self::delete_meta_of( $order ) ) {
					++$in_batch;
				}
			}
			$changed += $in_batch;
			// A batch that changed nothing would come back the same: stop rather than loop.
		} while ( $in_batch > 0 );
		return $changed;
	}

	/**
	 * Deletes our meta from one order and saves it.
	 *
	 * Typed `object` because PHPStan here has no WooCommerce stubs; the methods are checked instead.
	 *
	 * @param object $order A WC_Order.
	 * @return bool Whether anything was deleted.
	 */
	private static function delete_meta_of( object $order ): bool {
		if ( ! method_exists( $order, 'get_meta_data' ) || ! method_exists( $order, 'delete_meta_data' ) || ! method_exists( $order, 'save' ) ) {
			return false;
		}
		$keys = array();
		$rows = $order->get_meta_data();
		foreach ( is_array( $rows ) ? $rows : array() as $meta ) {
			$key = is_object( $meta ) && isset( $meta->key ) ? (string) $meta->key : '';
			if ( self::is_our_meta_key( $key ) ) {
				$keys[ $key ] = true;
			}
		}
		foreach ( array_keys( $keys ) as $key ) {
			$order->delete_meta_data( $key );
		}
		if ( $keys ) {
			$order->save();
		}
		return (bool) $keys;
	}

	/**
	 * Whether an order meta key is ours: `_perfcf_*` (labels, not-collected, classic values) or a block
	 * checkout value WooCommerce stored for one of our `perfcf/` fields.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function is_our_meta_key( string $key ): bool {
		foreach ( array( '_perfcf_', '_wc_other/perfcf/', '_wc_billing/perfcf/', '_wc_shipping/perfcf/' ) as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Test seam: replaces the migration list (null restores it).
	 *
	 * @internal
	 * @param array<int, callable>|null $migrations Migrations, `version => callable`.
	 * @return void
	 */
	public static function set_migrations( ?array $migrations ) {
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
