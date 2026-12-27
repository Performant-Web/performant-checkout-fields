<?php
/**
 * Shows an order's added-field values: order screen, emails, thank-you page, My Account.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Orders;

/**
 * `Orders\Display` (SPEC §9 component 8, F8). Reads only through `Orders\Values`; every label and value is
 * escaped at the point of output, also in plain-text emails (§6 item 6). No scripts or styles (§10).
 */
final class Display {

	const BOX_ID = 'perfcf_order_values';

	/**
	 * Hook the order screen, the order emails and the order details templates.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ), 10, 2 );
		add_action( 'woocommerce_email_order_meta', array( self::class, 'email' ), 20, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ) );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ), 10 );
		remove_action( 'woocommerce_email_order_meta', array( self::class, 'email' ), 20 );
		remove_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ) );
	}

	/**
	 * The "Checkout fields" box, on the HPOS and the legacy order screen alike; none when the order has no values.
	 *
	 * @param mixed $post_type Post type or screen id (unused).
	 * @param mixed $subject   The WP_Post or WC_Order being edited.
	 */
	public static function add_meta_box( $post_type = '', $subject = null ): void {
		$order = self::order_of( $subject );
		if ( ! function_exists( 'wc_get_page_screen_id' ) || ( array() === Values::for_order( $order ) && array() === Values::not_collected( $order ) ) ) {
			return;
		}
		add_meta_box(
			self::BOX_ID,
			__( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
			array( self::class, 'render_meta_box' ),
			wc_get_page_screen_id( 'shop-order' ),
			'side',
			'default'
		);
	}

	/**
	 * The box's content: a definition list, label then value, then "Not collected" for each required field an
	 * express payment left out (F7).
	 *
	 * @param mixed $subject A WP_Post or a WC_Order.
	 */
	public static function render_meta_box( $subject ): void {
		$order  = self::order_of( $subject );
		$values = Values::for_order( $order );
		foreach ( Values::not_collected( $order ) as $label ) {
			$values[] = array(
				'label' => $label,
				'value' => __( 'Not collected', 'performant-checkout-fields-for-woocommerce' ),
			);
		}
		if ( array() === $values ) {
			return;
		}
		echo '<dl>';
		foreach ( $values as $item ) {
			echo '<dt><strong>' . esc_html( $item['label'] ) . '</strong></dt><dd>' . nl2br( esc_html( $item['value'] ) ) . '</dd>';
		}
		echo '</dl>';
	}

	/**
	 * The values in an order email, HTML or plain text.
	 *
	 * @param mixed $order         The order.
	 * @param mixed $sent_to_admin Unused.
	 * @param mixed $plain_text    Whether the email is plain text.
	 * @param mixed $email         Unused.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- the hook's signature.
		$values = Values::for_order( $order );
		if ( array() === $values ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( wp_strip_all_tags( __( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ) ) ) . "\n";
			foreach ( $values as $item ) {
				echo esc_html( wp_strip_all_tags( $item['label'] ) . ': ' . wp_strip_all_tags( $item['value'] ) ) . "\n";
			}
			return;
		}
		self::list_html( $values, 'h2' );
	}

	/**
	 * The values under the order table on the thank-you page and My Account → Orders → View.
	 *
	 * @param mixed $order The order.
	 */
	public static function order_details( $order ): void {
		$values = Values::for_order( $order );
		if ( array() !== $values ) {
			self::list_html( $values, 'h2' );
		}
	}

	/**
	 * Heading and list, escaped.
	 *
	 * @param array<int, array{key: string, label: string, value: string}> $values Values.
	 * @param string                                                       $tag    Heading tag.
	 */
	private static function list_html( array $values, string $tag ): void {
		echo '<section class="perfcf-order-values"><' . esc_attr( $tag ) . '>' . esc_html__( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ) . '</' . esc_attr( $tag ) . '><ul>';
		foreach ( $values as $item ) {
			echo '<li><strong>' . esc_html( $item['label'] ) . ':</strong> ' . nl2br( esc_html( $item['value'] ) ) . '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * The order for what the screen passed: a WC_Order, or a WP_Post of the legacy screen.
	 *
	 * @param mixed $subject Post or order.
	 * @return mixed
	 */
	private static function order_of( $subject ) {
		return $subject instanceof \WP_Post && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $subject->ID ) : $subject;
	}
}
