<?php
/**
 * The "Checkout fields" Site Health test.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Health;

use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Classic\AddedFields;
use Performant\CheckoutFields\Classic\Filter;
use Performant\CheckoutFields\Fields\Store;
use Performant\CheckoutFields\Lifecycle;

/**
 * Reports what stops our fields working, with cause, fix and a Learn more link (SPEC §9 component 13, F10, §11).
 * Runs only when Site Health asks for it; nothing runs on page loads (SPEC §10).
 */
final class SiteHealthTest {

	const TEST      = 'perfcf_checkout_fields';
	const GUIDE_URL = 'https://performantweb.com/guides/performant-checkout-fields-for-woocommerce/';

	/**
	 * Hook the test.
	 */
	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'add_test' ) );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_filter( 'site_status_tests', array( self::class, 'add_test' ) );
	}

	/**
	 * Add the test to Site Health's direct tests.
	 *
	 * @param mixed $tests Registered tests.
	 * @return array<mixed>
	 */
	public static function add_test( $tests ): array {
		$tests                         = is_array( $tests ) ? $tests : array();
		$tests['direct'][ self::TEST ] = array(
			'label' => __( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
			'test'  => array( self::class, 'result' ),
		);
		return $tests;
	}

	/**
	 * The test result in Site Health's format.
	 *
	 * @return array<string, mixed>
	 */
	public static function result(): array {
		$problems = self::problems();
		$result   = array(
			'label'       => __( 'Checkout fields are working', 'performant-checkout-fields-for-woocommerce' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Nothing stops your checkout fields from working.', 'performant-checkout-fields-for-woocommerce' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST,
		);
		if ( array() === $problems ) {
			return $result;
		}

		$description = '';
		foreach ( $problems as $problem ) {
			$description .= '<p>' . esc_html( $problem['message'] ) . ' ' . esc_html( $problem['fix'] ) . '</p>';
		}
		$actions = sprintf(
			'<p><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
			esc_url( self::GUIDE_URL ),
			esc_html__( 'Learn more', 'performant-checkout-fields-for-woocommerce' )
		);
		if ( in_array( 'field_conflict', array_column( $problems, 'code' ), true ) ) {
			$actions .= sprintf( '<p><a href="%s">%s</a></p>', esc_url( Screen::url() ), esc_html__( 'Open Checkout fields', 'performant-checkout-fields-for-woocommerce' ) );
		}

		$result['label']          = 1 === count( $problems ) ? $problems[0]['message'] : __( 'Checkout fields have problems', 'performant-checkout-fields-for-woocommerce' );
		$result['status']         = 'recommended';
		$result['badge']['color'] = 'orange';
		$result['description']    = $description;
		$result['actions']        = $actions;
		return $result;
	}

	/**
	 * Every problem found; also read by Copy diagnostics.
	 *
	 * @return array<int, array{code: string, message: string, fix: string}>
	 */
	public static function problems(): array {
		$wc_version = Lifecycle::wc_version();
		if ( '' === $wc_version ) {
			return array();
		}
		if ( ! Lifecycle::woocommerce_ready() ) {
			return array(
				array(
					'code'    => 'old_woocommerce',
					/* translators: 1: installed WooCommerce version, 2: lowest supported version. */
					'message' => sprintf( __( 'Checkout fields are off: WooCommerce %1$s is older than %2$s.', 'performant-checkout-fields-for-woocommerce' ), $wc_version, Lifecycle::MIN_WC ),
					'fix'     => __( 'Update WooCommerce.', 'performant-checkout-fields-for-woocommerce' ),
				),
			);
		}

		$problems = array();
		if ( array() !== Store::fields() && ! self::checkout_page_has_checkout() ) {
			$problems[] = array(
				'code'    => 'no_checkout_page',
				'message' => __( "Your checkout page doesn't show WooCommerce's checkout, so added fields can't appear.", 'performant-checkout-fields-for-woocommerce' ),
				'fix'     => __( 'Set a page with the Checkout block or the [woocommerce_checkout] shortcode as the checkout page in WooCommerce → Settings → Advanced.', 'performant-checkout-fields-for-woocommerce' ),
			);
		}
		foreach ( FieldConflicts::find() as $field => $who ) {
			$problems[] = array(
				'code'    => 'field_conflict',
				/* translators: 1: plugin name(s), 2: field key. */
				'message' => sprintf( __( '%1$s also changes %2$s; our setting may not apply.', 'performant-checkout-fields-for-woocommerce' ), implode( ', ', $who ), $field ),
				'fix'     => __( 'Change the field in one plugin only.', 'performant-checkout-fields-for-woocommerce' ),
			);
		}
		return $problems;
	}

	/**
	 * Whether the page set as WooCommerce's checkout has the Checkout block or the classic shortcode.
	 *
	 * @return bool
	 */
	private static function checkout_page_has_checkout(): bool {
		$page = function_exists( 'wc_get_page_id' ) ? get_post( (int) wc_get_page_id( 'checkout' ) ) : null;
		if ( ! $page || 'trash' === $page->post_status ) {
			return false;
		}
		return has_block( 'woocommerce/checkout', $page ) || has_shortcode( $page->post_content, 'woocommerce_checkout' );
	}
}
