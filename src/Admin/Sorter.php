<?php
/**
 * Drag-and-drop order of the classic checkout fields.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Admin;

use Performant\CheckoutFields\Fields\Store;

/**
 * Builds the per-section lists for the Core fields tab, loads the script there only, and stores the order (SPEC §9
 * component 10, F4). `Classic\Filter` turns the stored order into priorities 10, 20, 30.
 */
final class Sorter {

	const SECTIONS = array( 'billing', 'shipping', 'order' );

	/**
	 * Hook the script.
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Load the script on our Core fields tab and nowhere else.
	 *
	 * @param string $hook_suffix The admin page's hook suffix.
	 */
	public static function enqueue( $hook_suffix ): void {
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads which tab shows.
		if ( Screen::hook() !== $hook_suffix || 'core' !== $tab ) {
			return;
		}
		wp_enqueue_script(
			'perfcf-sorter',
			plugins_url( 'assets/js/sorter.js', PERFCF_FILE ),
			array( 'jquery-ui-sortable', 'wp-a11y', 'wp-i18n' ),
			PERFCF_VERSION,
			true
		);
		wp_localize_script(
			'perfcf-sorter',
			'perfcfSorter',
			array(
				/* translators: 1: field label, 2: new position, 3: number of fields. */
				'moved' => __( '%1$s moved to position %2$d of %3$d.', 'performant-checkout-fields-for-woocommerce' ),
			)
		);
	}

	/**
	 * The fields of each section in their current checkout order: core fields (minus hidden ones) and our added
	 * fields. Other plugins' fields are not listed.
	 *
	 * @return array<string, array<string, string>> Labels by key, by section.
	 */
	public static function lists(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array_fill_keys( self::SECTIONS, array() );
		}
		$all   = WC()->checkout()->get_checkout_fields();
		$lists = array();
		foreach ( self::SECTIONS as $section ) {
			$fields = isset( $all[ $section ] ) && is_array( $all[ $section ] ) ? $all[ $section ] : array();
			$items  = array();
			$n      = 0;
			foreach ( $fields as $key => $field ) {
				if ( ! is_array( $field ) || ! self::is_ours( $section, (string) $key ) ) {
					continue;
				}
				$label         = isset( $field['label'] ) && is_string( $field['label'] ) && '' !== $field['label'] ? $field['label'] : (string) $key;
				$items[ $key ] = array(
					'label'    => wp_strip_all_tags( $label ),
					'priority' => isset( $field['priority'] ) && is_numeric( $field['priority'] ) ? (float) $field['priority'] : 0.0,
					'n'        => $n++,
				);
			}
			uasort(
				$items,
				static function ( $a, $b ) {
					return array( $a['priority'], $a['n'] ) <=> array( $b['priority'], $b['n'] );
				}
			);
			$lists[ $section ] = array_map(
				static function ( $item ) {
					return $item['label'];
				},
				$items
			);
		}
		return $lists;
	}

	/**
	 * Store the posted order. Keys that are not in the section's list, and repeats, are dropped.
	 *
	 * @param array<mixed> $post Unslashed POST data.
	 * @return array<string, mixed> The screen's result array.
	 */
	public static function save( array $post ): array {
		if ( ! current_user_can( Screen::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'performant-checkout-fields-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perfcf_save_order' );
		$posted = isset( $post['order'] ) && is_array( $post['order'] ) ? $post['order'] : array();
		$data   = Store::get();
		foreach ( self::lists() as $section => $labels ) {
			if ( ! isset( $posted[ $section ] ) || ! is_array( $posted[ $section ] ) ) {
				continue;
			}
			$keys = array();
			foreach ( $posted[ $section ] as $key ) {
				if ( is_string( $key ) && isset( $labels[ $key ] ) && ! in_array( $key, $keys, true ) ) {
					$keys[] = $key;
				}
			}
			$data['order'][ $section ] = $keys;
		}
		if ( ! Store::save( $data ) ) {
			return array(
				'tab'   => 'core',
				'error' => __( 'The order could not be saved.', 'performant-checkout-fields-for-woocommerce' ),
			);
		}
		return array(
			'redirect' => Screen::url(
				array(
					'tab'        => 'core',
					'perfcf_msg' => 'order',
				)
			),
		);
	}

	/**
	 * Whether a checkout field is one this tab lists: a core field or one we added.
	 *
	 * @param string $section Section name.
	 * @param string $key     Checkout field key.
	 * @return bool
	 */
	private static function is_ours( string $section, string $key ): bool {
		if ( 0 === strpos( $key, 'perfcf_' ) ) {
			return true;
		}
		if ( 'order' === $section ) {
			return 'order_comments' === $key;
		}
		return array_key_exists( substr( $key, strlen( $section ) + 1 ), CoreFields::names() ) && 0 === strpos( $key, $section . '_' );
	}
}
