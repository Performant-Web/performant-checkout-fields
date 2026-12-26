<?php
/**
 * Personal data exporter and eraser for added-field values, and the privacy policy text.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields;

use Performant\CheckoutFields\Classic\Save;
use Performant\CheckoutFields\Express\Guard;
use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Orders\Values;

/**
 * `Privacy` (SPEC §9 component 13, F9, §13). Works on the orders of the requested email: billing email or the
 * user with that email, as WooCommerce's own exporter finds them. Keeps `_perfcf_labels`: labels are the
 * owner's text, not the customer's.
 */
final class Privacy {

	const ID       = 'performant-checkout-fields-for-woocommerce';
	const GROUP_ID = 'perfcf-checkout-fields';
	const PER_PAGE = 50;

	/**
	 * Hook the exporter, the eraser and the policy text.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_content' ) );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		remove_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		remove_action( 'admin_init', array( self::class, 'add_policy_content' ) );
	}

	/**
	 * Add our exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function add_exporter( $exporters ): array {
		$exporters             = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add our eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function add_eraser( $erasers ): array {
		$erasers             = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * One export item per order with values: the order number, then each label and value as placed.
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$orders = self::orders( $email, $page );
		$data   = array();
		foreach ( $orders as $order ) {
			$values = perfcf_get_order_values( $order );
			if ( array() === $values || ! method_exists( $order, 'get_order_number' ) || ! method_exists( $order, 'get_id' ) ) {
				continue;
			}
			$fields = array(
				array(
					'name'  => __( 'Order', 'performant-checkout-fields-for-woocommerce' ),
					'value' => (string) $order->get_order_number(),
				),
			);
			foreach ( $values as $item ) {
				$fields[] = array(
					'name'  => $item['label'],
					'value' => $item['value'],
				);
			}
			$data[] = array(
				'group_id'    => self::GROUP_ID,
				'group_label' => __( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
				'item_id'     => 'perfcf-order-' . $order->get_id(),
				'data'        => $fields,
			);
		}
		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PER_PAGE,
		);
	}

	/**
	 * Delete the value meta of each order; nothing else on the order changes. Not gated on WooCommerce's
	 * "remove personal data from orders" setting: WordPress runs this only when the owner runs an erasure.
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page, from 1.
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		$orders  = self::orders( $email, $page );
		$removed = false;
		foreach ( $orders as $order ) {
			$removed = self::erase_order( $order ) || $removed;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $orders ) < self::PER_PAGE,
		);
	}

	/**
	 * Register the suggested privacy policy text.
	 */
	public static function add_policy_content(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Performant Checkout Fields for WooCommerce', wp_kses_post( wpautop( self::policy_text(), false ) ) );
		}
	}

	/**
	 * The suggested policy text (same facts as the readme's privacy section).
	 *
	 * @return string
	 */
	public static function policy_text(): string {
		return __( 'This store can ask for extra information at checkout, such as a tax ID, a purchase order number or a date. The store decides which fields to ask for. Your answers are stored with your order, as order data on this site, and kept as long as the order is kept. They are not sent anywhere by the plugin that adds these fields.', 'performant-checkout-fields-for-woocommerce' );
	}

	/**
	 * One page of the email's orders: billing email or the user with that email, by ID ascending.
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page, from 1.
	 * @return array<int, object>
	 */
	private static function orders( $email, $page ): array {
		$email = is_string( $email ) ? trim( $email ) : '';
		if ( '' === $email || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$customer = array( $email );
		$user     = get_user_by( 'email', $email );
		if ( $user instanceof \WP_User ) {
			$customer[] = (int) $user->ID;
		}
		$orders = wc_get_orders(
			array(
				'customer' => $customer,
				'type'     => 'shop_order',
				'limit'    => self::PER_PAGE,
				'page'     => max( 1, (int) $page ),
				'orderby'  => 'ID',
				'order'    => 'ASC',
			)
		);

		$found = array();
		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			$order = Values::resolve( $order );
			if ( null !== $order ) {
				$found[] = $order;
			}
		}
		return $found;
	}

	/**
	 * Delete one order's value meta, for every field named on the order or still defined.
	 *
	 * @param object $order Order.
	 * @return bool Whether any meta was deleted.
	 */
	private static function erase_order( object $order ): bool {
		if ( ! method_exists( $order, 'meta_exists' ) || ! method_exists( $order, 'delete_meta_data' ) || ! method_exists( $order, 'save' ) ) {
			return false;
		}
		$removed = false;
		foreach ( self::meta_keys( $order ) as $meta_key ) {
			if ( $order->meta_exists( $meta_key ) ) {
				$order->delete_meta_data( $meta_key );
				$removed = true;
			}
		}
		if ( $removed ) {
			$order->save();
		}
		return $removed;
	}

	/**
	 * The meta keys a value of ours can sit under, on either checkout.
	 *
	 * @param object $order Order.
	 * @return array<int, string>
	 */
	private static function meta_keys( object $order ): array {
		$labels = method_exists( $order, 'get_meta' ) ? $order->get_meta( Save::LABELS_META ) : '';
		$keys   = is_array( $labels ) ? array_map( 'strval', array_keys( $labels ) ) : array();
		foreach ( Store::fields() as $field ) {
			if ( is_array( $field ) && is_string( $field['key'] ?? null ) ) {
				$keys[] = $field['key'];
			}
		}
		$meta_keys = array();
		foreach ( array_unique( array_diff( $keys, array( '' ) ) ) as $key ) {
			array_push(
				$meta_keys,
				'_perfcf_' . $key,
				'_perfcf_shipping_' . $key,
				'_wc_other/perfcf/' . $key,
				'_wc_billing/perfcf/' . $key,
				'_wc_shipping/perfcf/' . $key
			);
		}
		// A field keyed `labels` or `not_collected` must not take our own bookkeeping meta with it.
		return array_values( array_diff( $meta_keys, array( Save::LABELS_META, Guard::NOT_COLLECTED ) ) );
	}
}
