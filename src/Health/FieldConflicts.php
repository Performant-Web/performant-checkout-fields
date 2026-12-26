<?php
/**
 * Finds other callbacks on `woocommerce_checkout_fields` that change the fields we manage.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Health;

use Performant\CheckoutFields\Classic\AddedFields;
use Performant\CheckoutFields\Classic\Filter;
use Performant\CheckoutFields\Fields\Store;

/**
 * Part of the Site Health test (F10, SPEC §11): runs each other callback alone on WooCommerce's fields plus ours,
 * and reports the managed keys it changes or removes, with the plugin the callback lives in.
 */
final class FieldConflicts {

	const HOOK = 'woocommerce_checkout_fields';

	/**
	 * Field key => names of the plugins that change it.
	 *
	 * @return array<string, string[]>
	 */
	public static function find(): array {
		global $wp_filter;
		if ( ! function_exists( 'WC' ) || ! isset( $wp_filter[ self::HOOK ] ) ) {
			return array();
		}
		$base    = self::base_fields();
		$managed = self::managed_keys( $base );
		if ( array() === $managed ) {
			return array();
		}
		// A field we hide may be missing from WooCommerce's own fields; a stand-in lets us see a callback remove it.
		foreach ( $managed as $pair ) {
			if ( isset( $base[ $pair[0] ] ) && ! isset( $base[ $pair[0] ][ $pair[1] ] ) ) {
				$base[ $pair[0] ][ $pair[1] ] = array( 'label' => $pair[1] );
			}
		}
		$found = array();
		foreach ( $wp_filter[ self::HOOK ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $registered ) {
				$callback = $registered['function'];
				if ( is_array( $callback ) && Filter::class === $callback[0] ) {
					continue;
				}
				foreach ( self::changed_keys( $callback, $base, $managed ) as $key ) {
					$found[ $key ][ self::owner( $callback ) ] = true;
				}
			}
		}
		return array_map( 'array_keys', $found );
	}

	/**
	 * WooCommerce's checkout fields as they are before any callback of the hook, with our added fields in place.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function base_fields(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		$countries = WC()->countries;
		$fields    = array(
			'billing'  => $countries->get_address_fields( '', 'billing_' ),
			'shipping' => $countries->get_address_fields( '', 'shipping_' ),
			'account'  => array(),
			'order'    => array( 'order_comments' => array( 'label' => 'Order notes' ) ),
		);
		return AddedFields::add( $fields, Store::fields() );
	}

	/**
	 * Keys we set something on: core fields with a non-default setting, and the added fields.
	 *
	 * @param array<string, array<string, mixed>> $base Base fields.
	 * @return array<int, array{0: string, 1: string}> Section and key.
	 */
	private static function managed_keys( array $base ): array {
		$managed = array();
		foreach ( Store::core() as $name => $setting ) {
			$setting = is_array( $setting ) ? $setting : array();
			if ( ( $setting['state'] ?? 'default' ) === 'default' && empty( $setting['label'] ) && empty( $setting['placeholder'] ) ) {
				continue;
			}
			$keys = 'order_comments' === $name ? array( 'order' => 'order_comments' ) : array(
				'billing'  => 'billing_' . $name,
				'shipping' => 'shipping_' . $name,
			);
			foreach ( $keys as $section => $key ) {
				$managed[] = array( $section, $key );
			}
		}
		foreach ( $base as $section => $fields ) {
			foreach ( array_keys( $fields ) as $key ) {
				if ( 0 === strpos( (string) $key, 'perfcf_' ) ) {
					$managed[] = array( $section, (string) $key );
				}
			}
		}
		return $managed;
	}

	/**
	 * The managed keys one callback changes or removes.
	 *
	 * @param mixed                                   $callback Callback.
	 * @param array<string, array<string, mixed>>     $base     Base fields.
	 * @param array<int, array{0: string, 1: string}> $managed  Section and key pairs.
	 * @return string[]
	 */
	private static function changed_keys( $callback, array $base, array $managed ): array {
		if ( ! is_callable( $callback ) ) {
			return array();
		}
		try {
			$after = call_user_func( $callback, $base );
		} catch ( \Throwable $e ) {
			return array();
		}
		if ( ! is_array( $after ) ) {
			return array();
		}
		$changed = array();
		foreach ( $managed as $pair ) {
			list( $section, $key ) = $pair;
			if ( ! isset( $base[ $section ][ $key ] ) ) {
				continue;
			}
			if ( ! isset( $after[ $section ][ $key ] ) || $after[ $section ][ $key ] != $base[ $section ][ $key ] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Arrays compared by value.
				$changed[] = $key;
			}
		}
		return array_unique( $changed );
	}

	/**
	 * The plugin a callback is defined in, or a generic name for a theme or mu-plugin.
	 *
	 * @param mixed $callback Callback.
	 * @return string
	 */
	private static function owner( $callback ): string {
		$generic = __( 'A theme or mu-plugin', 'performant-checkout-fields-for-woocommerce' );
		try {
			if ( is_array( $callback ) ) {
				$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_object( $callback ) && ! $callback instanceof \Closure ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				$reflection = new \ReflectionFunction( $callback );
			}
		} catch ( \ReflectionException $e ) {
			return $generic;
		}
		$file = wp_normalize_path( (string) $reflection->getFileName() );
		$dir  = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		if ( '' === $file || 0 !== strpos( $file, $dir ) ) {
			return $generic;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $plugin_file => $data ) {
			$folder = dirname( $plugin_file );
			$root   = '.' === $folder ? $dir . $plugin_file : $dir . $folder . '/';
			if ( 0 === strpos( $file, $root ) ) {
				return '' !== $data['Name'] ? $data['Name'] : $folder;
			}
		}
		return explode( '/', substr( $file, strlen( $dir ) ) )[0];
	}
}
