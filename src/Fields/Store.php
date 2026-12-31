<?php
/**
 * Reads and writes the one option that holds everything the plugin stores about fields.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Fields;

/**
 * The `perfcf_fields` option (SPEC §9 Data). Callers pass validated definitions; this class does not validate them.
 */
final class Store {

	const OPTION     = 'perfcf_fields';
	const VERSION    = 2;
	const MAX_FIELDS = 30;

	/**
	 * Request cache of the normalised option; null until first read.
	 *
	 * @var array<mixed>|null
	 */
	private static $cache = null;

	/**
	 * The option, normalised: missing or corrupt parts become their empty defaults.
	 *
	 * @return array<mixed>
	 */
	public static function get() {
		if ( null === self::$cache ) {
			self::$cache = self::normalise( get_option( self::OPTION, array() ) );
		}
		return self::$cache;
	}

	/**
	 * Whether the option has been saved. Reads the autoloaded options already in memory, so it never queries:
	 * front-end code that has nothing to do without settings asks first (SPEC §10).
	 *
	 * @return bool
	 */
	public static function is_saved() {
		return array_key_exists( self::OPTION, wp_load_alloptions() );
	}

	/**
	 * Added-field definitions, in creation order.
	 *
	 * @return array<mixed>
	 */
	public static function fields() {
		return self::get()['fields'];
	}

	/**
	 * Core field settings, keyed by core field name.
	 *
	 * @return array<mixed>
	 */
	public static function core() {
		return self::get()['core'];
	}

	/**
	 * Owner's classic field order, keyed by section.
	 *
	 * @return array<mixed>
	 */
	public static function order() {
		return self::get()['order'];
	}

	/**
	 * Keys of deleted added fields, never reused.
	 *
	 * @return string[]
	 */
	public static function deleted_keys() {
		return self::get()['deleted_keys'];
	}

	/**
	 * Writes the whole option. Refuses (false, nothing written) over 30 fields or a protected field made hidden or optional.
	 *
	 * @param array<mixed> $data The option contents.
	 * @return bool
	 */
	public static function save( array $data ) {
		$data = self::normalise( $data );
		if ( count( $data['fields'] ) > self::MAX_FIELDS || self::breaks_protection( $data['core'] ) ) {
			return false;
		}
		$data['version'] = self::VERSION;

		$current = get_option( self::OPTION, null );
		if ( $current !== $data && ! update_option( self::OPTION, $data, true ) ) {
			return false;
		}
		self::$cache = $data;
		return true;
	}

	/**
	 * Removes an added field's definition and its classic keys from the order, and records the key as used.
	 *
	 * @param string $key Field key, such as `po_number`.
	 * @return bool
	 */
	public static function delete_field( $key ) {
		$data           = self::get();
		$data['fields'] = array_values(
			array_filter(
				$data['fields'],
				static function ( $field ) use ( $key ) {
					return ! isset( $field['key'] ) || $field['key'] !== $key;
				}
			)
		);

		$classic = array( 'perfcf_' . $key, 'perfcf_shipping_' . $key );
		foreach ( $data['order'] as $section => $keys ) {
			$data['order'][ $section ] = array_values( array_diff( $keys, $classic ) );
		}

		if ( ! in_array( $key, $data['deleted_keys'], true ) ) {
			$data['deleted_keys'][] = $key;
		}
		return self::save( $data );
	}

	/**
	 * Hooks the writers that follow changes made outside our screen.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_type_changed', array( self::class, 'product_type_changed' ), 10, 3 );
	}

	/**
	 * Unhook (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_action( 'woocommerce_product_type_changed', array( self::class, 'product_type_changed' ), 10 );
	}

	/**
	 * A product a cart rule names became, or stopped being, variable: its id joins or leaves that rule's `variable`
	 * list (SPEC F15). Fired by WooCommerce 11.4.2 in WC_Product_Data_Store_CPT::handle_updated_props()
	 * (includes/data-stores/class-wc-product-data-store-cpt.php line 1257) with the new type, which is used rather
	 * than a reload. The option is written once, and not at all for a product no rule names.
	 *
	 * @param mixed $product  The product.
	 * @param mixed $from     Its old type.
	 * @param mixed $to       Its new type.
	 */
	public static function product_type_changed( $product, $from = '', $to = '' ): void {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$id      = (int) $product->get_id();
		$data    = self::get();
		$changed = false;
		foreach ( $data['fields'] as $index => $field ) {
			$products = isset( $field['cart']['products'] ) && is_array( $field['cart']['products'] ) ? array_map( 'intval', $field['cart']['products'] ) : array();
			if ( ! in_array( $id, $products, true ) ) {
				continue;
			}
			$cart = self::without_variable( $field['cart'], $id );
			if ( 'variable' === $to ) {
				$cart['variable'] = array_values( array_intersect( $products, array_merge( $cart['variable'] ?? array(), array( $id ) ) ) );
			}
			if ( $cart !== $field['cart'] ) {
				$data['fields'][ $index ]['cart'] = $cart;
				$changed                          = true;
			}
		}
		if ( $changed ) {
			self::save( $data );
		}
	}

	/**
	 * A cart rule with the id taken out of its `variable` list; the list is removed when left empty.
	 *
	 * @param array<mixed> $cart A cart rule.
	 * @param int          $id   Product id.
	 * @return array<mixed>
	 */
	private static function without_variable( array $cart, $id ) {
		if ( ! isset( $cart['variable'] ) ) {
			return $cart;
		}
		$variable = array();
		foreach ( is_array( $cart['variable'] ) ? $cart['variable'] : array() as $kept ) {
			if ( (int) $kept !== (int) $id ) {
				$variable[] = (int) $kept;
			}
		}
		unset( $cart['variable'] );
		if ( array() !== $variable ) {
			$cart['variable'] = $variable;
		}
		return $cart;
	}

	/**
	 * Removes a deleted product's or category's id from every field's cart rule; writes the option only when an id
	 * was there. A rule left with no ids keeps its `cart` key with two empty lists, which `Rules` reads as no rule
	 * (SPEC F13: the field is then shown always), so checkout never checks whether an id still exists (SPEC §10).
	 *
	 * @param string $part `products` or `categories`.
	 * @param int    $id   The deleted id.
	 * @return void
	 */
	public static function forget_cart_id( $part, $id ) {
		$data    = self::get();
		$changed = false;
		foreach ( $data['fields'] as $index => $field ) {
			$ids = isset( $field['cart'][ $part ] ) && is_array( $field['cart'][ $part ] ) ? $field['cart'][ $part ] : array();
			if ( ! in_array( (int) $id, array_map( 'intval', $ids ), true ) ) {
				continue;
			}
			$cart          = is_array( $field['cart'] ) ? $field['cart'] : array();
			$cart[ $part ] = array_values(
				array_filter(
					$ids,
					static function ( $kept ) use ( $id ) {
						return (int) $kept !== (int) $id;
					}
				)
			);

			$data['fields'][ $index ]['cart'] = array_merge(
				array(
					'products'   => array(),
					'categories' => array(),
				),
				'products' === $part ? self::without_variable( $cart, (int) $id ) : $cart
			);

			$changed = true;
		}
		if ( $changed ) {
			self::save( $data );
		}
	}

	/**
	 * The version the stored option was written at, before normalising: null when there is no option, 0 when it
	 * carries no version.
	 *
	 * @return int|null
	 */
	public static function stored_version() {
		// Never saved: answer from the autoloaded options in memory, as get_option() would query for a missing one
		// on every admin request (SPEC §10).
		if ( ! self::is_saved() ) {
			return null;
		}
		$raw = get_option( self::OPTION, null );
		if ( null === $raw ) {
			return null;
		}
		return is_array( $raw ) && isset( $raw['version'] ) && is_numeric( $raw['version'] ) ? (int) $raw['version'] : 0;
	}

	/**
	 * Forgets the request cache (tests, and after the option is changed elsewhere).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Whether any protected field is set to hidden or optional.
	 *
	 * @param array<mixed> $core Normalised core settings.
	 * @return bool
	 */
	private static function breaks_protection( array $core ) {
		foreach ( $core as $name => $setting ) {
			if ( ProtectedFields::is_protected( $name ) && in_array( $setting['state'], array( 'hidden', 'optional' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fills missing parts and drops values of the wrong type.
	 *
	 * @param mixed $raw What the option holds.
	 * @return array<mixed>
	 */
	private static function normalise( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$core = array();
		foreach ( self::list_of_arrays( $raw, 'core', true ) as $name => $setting ) {
			if ( ! is_string( $name ) ) {
				continue;
			}
			$core[ $name ] = array(
				'state'       => isset( $setting['state'] ) && is_string( $setting['state'] ) ? $setting['state'] : 'default',
				'label'       => isset( $setting['label'] ) && is_string( $setting['label'] ) ? $setting['label'] : '',
				'placeholder' => isset( $setting['placeholder'] ) && is_string( $setting['placeholder'] ) ? $setting['placeholder'] : '',
			);
		}

		$order = array();
		foreach ( self::list_of_arrays( $raw, 'order', true ) as $section => $keys ) {
			if ( is_string( $section ) ) {
				$order[ $section ] = array_values( array_filter( $keys, 'is_string' ) );
			}
		}

		$deleted = isset( $raw['deleted_keys'] ) && is_array( $raw['deleted_keys'] ) ? $raw['deleted_keys'] : array();

		return array(
			'version'      => self::VERSION,
			'fields'       => array_values( array_filter( self::list_of_arrays( $raw, 'fields', false ), 'is_array' ) ),
			'core'         => $core,
			'order'        => $order,
			'deleted_keys' => array_values( array_filter( $deleted, 'is_string' ) ),
		);
	}

	/**
	 * A part of the option as an array, with non-array members dropped.
	 *
	 * @param array<mixed> $raw    The option.
	 * @param string       $part   Part name.
	 * @param bool         $by_key Whether the part is a map (keys kept) or a list.
	 * @return array<mixed>
	 */
	private static function list_of_arrays( array $raw, $part, $by_key ) {
		$value = isset( $raw[ $part ] ) && is_array( $raw[ $part ] ) ? $raw[ $part ] : array();
		return $by_key ? array_filter( $value, 'is_array' ) : $value;
	}
}
