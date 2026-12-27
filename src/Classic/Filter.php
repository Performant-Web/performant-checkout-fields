<?php
/**
 * Applies the stored fields, core-field settings and order to the classic checkout.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Classic;

use Performant\CheckoutFields\Fields\ProtectedFields;
use Performant\CheckoutFields\Fields\Rules;
use Performant\CheckoutFields\Fields\Store;

/**
 * `woocommerce_checkout_fields`: add, remove, require, relabel, priority (SPEC §9 component 4, F1, F2, F4).
 * The address hooks get the same changes so WooCommerce's address script does not undo them on a country change.
 */
final class Filter {

	/**
	 * After other plugins' filters at the default 10; WooCommerce validates later, from the filtered array (SPEC §15 item 3).
	 */
	const PRIORITY = 1000;

	const ADDRESS_NAMES = array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode' );

	/**
	 * Hook the filters.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'checkout_fields' ), self::PRIORITY );
		add_filter( 'woocommerce_default_address_fields', array( self::class, 'default_address_fields' ), self::PRIORITY );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'country_locale' ), self::PRIORITY );
	}

	/**
	 * Unhook the filters (Plugin::reset()).
	 */
	public static function unregister(): void {
		remove_filter( 'woocommerce_checkout_fields', array( self::class, 'checkout_fields' ), self::PRIORITY );
		remove_filter( 'woocommerce_default_address_fields', array( self::class, 'default_address_fields' ), self::PRIORITY );
		remove_filter( 'woocommerce_get_country_locale', array( self::class, 'country_locale' ), self::PRIORITY );
	}

	/**
	 * The checkout fields with our changes; unchanged when nothing is stored.
	 *
	 * @param mixed $fields Checkout fields by section.
	 * @return mixed
	 */
	public static function checkout_fields( $fields ) {
		if ( ! is_array( $fields ) || self::nothing_stored() ) {
			return $fields;
		}
		foreach ( Store::core() as $name => $setting ) {
			foreach ( self::classic_keys( (string) $name ) as $section => $key ) {
				if ( ! isset( $fields[ $section ][ $key ] ) || ! is_array( $fields[ $section ][ $key ] ) ) {
					continue;
				}
				$changed = self::apply_core( $fields[ $section ][ $key ], (string) $name, $setting, true );
				if ( null === $changed ) {
					unset( $fields[ $section ][ $key ] );
				} else {
					$fields[ $section ][ $key ] = $changed;
				}
			}
		}
		$fields = AddedFields::add( $fields, AddedFields::matching_cart( Store::fields(), self::cart() ) );
		foreach ( Store::order() as $section => $keys ) {
			if ( isset( $fields[ $section ] ) && is_array( $fields[ $section ] ) ) {
				$fields[ $section ] = self::reorder( $fields[ $section ], $keys );
			}
		}
		return $fields;
	}

	/**
	 * The cart's product ids (a variation as its parent) and, only when a rule needs them, its category ids with
	 * their ancestors (SPEC §15 item 7). Nothing is read when no field has a cart rule or there is no cart (admin,
	 * REST, CLI): SPEC §10.
	 *
	 * @return array{products: int[], categories: int[]}
	 */
	public static function cart(): array {
		$cart   = array(
			'products'   => array(),
			'categories' => array(),
		);
		$fields = Store::fields();
		if ( ! Rules::any_cart_rule( $fields ) || ! function_exists( 'WC' ) || null === WC()->cart ) {
			return $cart;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['product_id'] ) && (int) $item['product_id'] > 0 ) {
				$cart['products'][] = (int) $item['product_id'];
			}
		}
		$cart['products'] = array_values( array_unique( $cart['products'] ) );
		if ( array() === $cart['products'] || ! Rules::needs_categories( $fields ) || ! function_exists( 'wc_get_product_cat_ids' ) ) {
			return $cart;
		}
		// The posts and their terms in one query each when not cached, instead of one each per product.
		_prime_post_caches( $cart['products'], true, false );
		foreach ( $cart['products'] as $product_id ) {
			$cart['categories'] = array_merge( $cart['categories'], array_map( 'intval', wc_get_product_cat_ids( $product_id ) ) );
		}
		$cart['categories'] = array_values( array_unique( $cart['categories'] ) );
		return $cart;
	}

	/**
	 * WooCommerce's default address fields with our required, label, placeholder and priority changes.
	 *
	 * @param mixed $fields Address fields keyed by name (`company`, …).
	 * @return mixed
	 */
	public static function default_address_fields( $fields ) {
		if ( ! is_array( $fields ) || self::nothing_stored() ) {
			return $fields;
		}
		$core       = Store::core();
		$priorities = self::address_priorities();
		foreach ( self::ADDRESS_NAMES as $name ) {
			if ( ! isset( $fields[ $name ] ) || ! is_array( $fields[ $name ] ) ) {
				continue;
			}
			if ( isset( $core[ $name ] ) ) {
				$fields[ $name ] = (array) self::apply_core( $fields[ $name ], $name, $core[ $name ], false );
			}
			if ( isset( $priorities[ $name ] ) ) {
				$fields[ $name ]['priority'] = $priorities[ $name ];
			}
		}
		return $fields;
	}

	/**
	 * Country locale entries: where an entry sets `required`, `label` or `priority` for a field we changed, ours wins.
	 *
	 * @param mixed $locale Entries by country code, then field name.
	 * @return mixed
	 */
	public static function country_locale( $locale ) {
		if ( ! is_array( $locale ) || self::nothing_stored() ) {
			return $locale;
		}
		$core       = Store::core();
		$priorities = self::address_priorities();
		foreach ( $locale as $country => $entries ) {
			if ( ! is_array( $entries ) ) {
				continue;
			}
			foreach ( self::ADDRESS_NAMES as $name ) {
				if ( ! isset( $entries[ $name ] ) || ! is_array( $entries[ $name ] ) ) {
					continue;
				}
				$entry = $entries[ $name ];
				if ( isset( $core[ $name ] ) ) {
					$entry = array_intersect_key( (array) self::apply_core( $entry, $name, $core[ $name ], false ), $entry );
				}
				if ( isset( $entry['priority'], $priorities[ $name ] ) ) {
					$entry['priority'] = $priorities[ $name ];
				}
				$locale[ $country ][ $name ] = $entry;
			}
		}
		return $locale;
	}

	/**
	 * One field with a core setting applied; null when it is to be removed. Protected fields are never removed or
	 * made optional, whatever is stored (SPEC §6 item 1). A field WooCommerce hides for the country is never made
	 * required: the shopper could not fill it.
	 *
	 * @param array<mixed> $field   Field arguments.
	 * @param string       $name    Core field name.
	 * @param mixed        $setting Stored setting (state, label, placeholder).
	 * @param bool         $remove  Whether `hidden` removes the field.
	 * @return array<mixed>|null
	 */
	private static function apply_core( array $field, $name, $setting, $remove ) {
		$setting   = is_array( $setting ) ? $setting : array();
		$state     = isset( $setting['state'] ) ? $setting['state'] : 'default';
		$protected = ProtectedFields::is_protected( $name );

		if ( 'hidden' === $state && ! $protected ) {
			return $remove ? null : $field;
		}
		if ( 'required' === $state && empty( $field['hidden'] ) ) {
			$field['required'] = true;
		} elseif ( 'optional' === $state && ! $protected ) {
			$field['required'] = false;
		}
		foreach ( array( 'label', 'placeholder' ) as $text ) {
			if ( isset( $setting[ $text ] ) && is_string( $setting[ $text ] ) && '' !== $setting[ $text ] ) {
				$field[ $text ] = $setting[ $text ];
			}
		}
		return $field;
	}

	/**
	 * The classic keys a core setting applies to, by section.
	 *
	 * @param string $name Core field name.
	 * @return array<string, string>
	 */
	private static function classic_keys( $name ) {
		if ( 'order_comments' === $name ) {
			return array( 'order' => 'order_comments' );
		}
		return array(
			'billing'  => 'billing_' . $name,
			'shipping' => 'shipping_' . $name,
		);
	}

	/**
	 * A section in the owner's order: listed keys get 10, 20, 30 …; the rest follow in their own order (F4).
	 *
	 * @param array<mixed> $section Fields of one section.
	 * @param mixed        $keys    Stored order for the section.
	 * @return array<mixed>
	 */
	private static function reorder( array $section, $keys ) {
		$listed = self::listed_priorities( is_array( $keys ) ? $keys : array(), array_keys( $section ) );
		$out    = array();
		foreach ( $listed as $key => $priority ) {
			$out[ $key ]             = (array) $section[ $key ];
			$out[ $key ]['priority'] = $priority;
		}

		$rest = array_diff_key( $section, $out );
		uasort(
			$rest,
			static function ( $a, $b ) {
				return (float) ( $a['priority'] ?? 0 ) <=> (float) ( $b['priority'] ?? 0 );
			}
		);
		$priority = 10 * count( $out );
		foreach ( $rest as $key => $field ) {
			$priority += 10;
			if ( is_array( $field ) ) {
				$field['priority'] = $priority;
			}
			$out[ $key ] = $field;
		}
		return $out;
	}

	/**
	 * Priorities 10, 20, 30 … for the listed keys that are present, in list order.
	 *
	 * @param array<mixed> $keys    Stored order.
	 * @param array<mixed> $present Keys present in the section.
	 * @return array<string, int>
	 */
	private static function listed_priorities( array $keys, array $present ) {
		$priorities = array();
		foreach ( $keys as $key ) {
			if ( is_string( $key ) && ! isset( $priorities[ $key ] ) && in_array( $key, $present, true ) ) {
				$priorities[ $key ] = 10 * ( count( $priorities ) + 1 );
			}
		}
		return $priorities;
	}

	/**
	 * The address-field priorities from the billing order (shipping when billing has none), by unprefixed name, for
	 * the address script, which shares one set of priorities between both forms. Fields we remove are not counted.
	 *
	 * @return array<string, int>
	 */
	private static function address_priorities() {
		$order   = Store::order();
		$section = ! empty( $order['billing'] ) ? 'billing' : 'shipping';
		$keys    = isset( $order[ $section ] ) && is_array( $order[ $section ] ) ? $order[ $section ] : array();
		$present = array();
		foreach ( $keys as $key ) {
			$name = is_string( $key ) ? substr( $key, strlen( $section ) + 1 ) : '';
			if ( ! self::is_removed( $name ) ) {
				$present[] = $key;
			}
		}
		$names = array();
		foreach ( self::listed_priorities( $keys, $present ) as $key => $priority ) {
			$names[ substr( $key, strlen( $section ) + 1 ) ] = $priority;
		}
		return $names;
	}

	/**
	 * Whether our core setting removes this field.
	 *
	 * @param string $name Core field name.
	 * @return bool
	 */
	private static function is_removed( $name ) {
		$core = Store::core();
		return isset( $core[ $name ]['state'] ) && 'hidden' === $core[ $name ]['state'] && ! ProtectedFields::is_protected( $name );
	}

	/**
	 * Whether the option holds nothing that changes the checkout.
	 *
	 * @return bool
	 */
	private static function nothing_stored() {
		return array() === Store::fields() && array() === Store::core() && array() === Store::order();
	}
}
