<?php
/**
 * The plain-text "Copy diagnostics" block.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Health;

use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Lifecycle;

/**
 * Builds the facts a support request needs, for our screen and Site Health → Info (SPEC §9 component 13, CORE C8).
 * It holds no labels, options, placeholders, order data, emails or values: the owner pastes it, nothing is sent.
 */
final class Diagnostics {

	/**
	 * Hook Site Health → Info.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Add our section to Site Health → Info, one field per line.
	 *
	 * @param mixed $info Sections so far.
	 * @return array<mixed>
	 */
	public static function add_section( $info ): array {
		$info   = is_array( $info ) ? $info : array();
		$fields = array();
		foreach ( self::lines() as $i => $line ) {
			$parts                    = explode( ': ', $line, 2 );
			$fields[ 'perfcf_' . $i ] = array(
				'label' => $parts[0],
				'value' => $parts[1] ?? '',
			);
		}
		$info['performant-checkout-fields'] = array(
			'label'  => __( 'Performant Checkout Fields', 'performant-checkout-fields-for-woocommerce' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The whole block.
	 *
	 * @return string
	 */
	public static function text(): string {
		return implode( "\n", self::lines() );
	}

	/**
	 * The block, one "name: value" per line.
	 *
	 * @return string[]
	 */
	public static function lines(): array {
		global $wpdb;
		$home  = wp_parse_url( home_url() );
		$lines = array(
			'home: ' . ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'database: ' . ( isset( $wpdb ) ? $wpdb->db_version() : '' ),
			'web server: ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '' ),
			'WooCommerce: ' . Lifecycle::wc_version() . ' (needs ' . Lifecycle::MIN_WC . ')',
			'plugin: ' . ( defined( 'PERFCF_VERSION' ) ? PERFCF_VERSION : '' ),
			'HPOS: ' . ( self::hpos() ? 'on' : 'off' ),
			'checkout type: ' . self::checkout_type(),
		);
		foreach ( Store::fields() as $field ) {
			$lines[] = sprintf(
				'added field: %s, %s, %s, %s',
				self::plain( $field['key'] ?? '' ),
				self::plain( $field['type'] ?? '' ),
				self::plain( $field['location'] ?? '' ),
				empty( $field['required'] ) ? 'optional' : 'required'
			);
		}
		foreach ( Store::core() as $name => $setting ) {
			$state = is_array( $setting ) ? ( $setting['state'] ?? 'default' ) : 'default';
			if ( 'default' !== $state ) {
				$lines[] = self::plain( $name ) . ': ' . self::plain( $state );
			}
		}
		$lines[] = 'theme: ' . self::theme();
		foreach ( self::plugins() as $plugin ) {
			$lines[] = 'active plugin: ' . $plugin;
		}
		foreach ( SiteHealthTest::problems() as $problem ) {
			$lines[] = 'problem: ' . $problem['message'] . ' ' . $problem['fix'];
		}
		return $lines;
	}

	/**
	 * "block", "shortcode" or "neither" for WooCommerce's checkout page.
	 *
	 * @return string
	 */
	public static function checkout_type(): string {
		$page = function_exists( 'wc_get_page_id' ) ? get_post( (int) wc_get_page_id( 'checkout' ) ) : null;
		if ( ! $page || 'trash' === $page->post_status ) {
			return 'neither';
		}
		if ( has_block( 'woocommerce/checkout', $page ) ) {
			return 'block';
		}
		return has_shortcode( $page->post_content, 'woocommerce_checkout' ) ? 'shortcode' : 'neither';
	}

	/**
	 * Whether WooCommerce stores orders in its own tables.
	 *
	 * @return bool
	 */
	private static function hpos(): bool {
		return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * The active theme, name and version.
	 *
	 * @return string
	 */
	private static function theme(): string {
		$theme = wp_get_theme();
		return self::plain( $theme->get( 'Name' ) ) . ' ' . self::plain( $theme->get( 'Version' ) );
	}

	/**
	 * Active plugins, name and version.
	 *
	 * @return string[]
	 */
	private static function plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$out = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$out[] = self::plain( $all[ $file ]['Name'] ) . ' ' . self::plain( $all[ $file ]['Version'] );
			}
		}
		return $out;
	}

	/**
	 * One line of plain text.
	 *
	 * @param mixed $value Anything.
	 * @return string
	 */
	private static function plain( $value ): string {
		return is_scalar( $value ) ? trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) ) : '';
	}
}
