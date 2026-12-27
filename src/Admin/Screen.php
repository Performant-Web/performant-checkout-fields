<?php
/**
 * The WooCommerce → Checkout fields screen.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields\Admin;

use Performant\CheckoutFields\Fields\Definition;
use Performant\CheckoutFields\Fields\ProtectedFields;
use Performant\CheckoutFields\Fields\Store;
use WP_Error;

/**
 * Menu entry, request handling and rendering of the "Added fields" tab (SPEC §9 component 9, F1).
 * Forms post to this page and are handled on its load- hook, so an invalid form is shown again with what the
 * owner typed and nothing is kept between requests.
 */
final class Screen {

	const SLUG       = 'perfcf';
	const CAPABILITY = 'manage_woocommerce';
	const KEEP_DATA  = 'perfcf_keep_data';

	/**
	 * The page's hook suffix, set when the menu is added.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * The page's hook suffix; empty before the menu is added.
	 */
	public static function hook(): string {
		return self::$hook;
	}

	/**
	 * Hook the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Load the copy script on our screen and nowhere else.
	 *
	 * @param string $hook_suffix The admin page's hook suffix.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script( 'perfcf-diagnostics', plugins_url( 'assets/js/diagnostics.js', PERFCF_FILE ), array(), PERFCF_VERSION, true );
		wp_localize_script( 'perfcf-diagnostics', 'perfcfDiagnostics', array( 'copied' => __( 'Copied.', 'performant-checkout-fields-for-woocommerce' ) ) );
		self::enqueue_product_search();
	}

	/**
	 * WooCommerce's own product search for the "Show this field" section (F13), on our screen only.
	 */
	private static function enqueue_product_search(): void {
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_add_inline_script(
			'wc-enhanced-select',
			'if ( typeof wc_enhanced_select_params !== "undefined" ) { wc_enhanced_select_params.i18n_no_matches = ' . wp_json_encode( __( 'No products found', 'performant-checkout-fields-for-woocommerce' ) ) . '; }',
			'after'
		);
	}

	/**
	 * Add the one submenu, and handle our requests before any output.
	 */
	public static function add_menu(): void {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
			__( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ),
			self::CAPABILITY,
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook ) {
			self::$hook = $hook;
			add_action( 'load-' . $hook, array( self::class, 'handle_request' ) );
		}
	}

	/**
	 * On a POST: check, act, and redirect; an invalid form is kept for render().
	 */
	public static function handle_request(): void {
		if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
			return;
		}
		$result = self::process( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in process().
		if ( isset( $result['redirect'] ) ) {
			wp_safe_redirect( $result['redirect'] );
			exit;
		}
		$GLOBALS['perfcf_screen_state'] = $result;
	}

	/**
	 * Run one POST. Returns ['redirect' => url] when done, or the state to show the form again.
	 *
	 * @param array<mixed> $post Unslashed POST data.
	 * @return array<string, mixed>
	 */
	public static function process( array $post ): array {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'performant-checkout-fields-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$what = isset( $post['perfcf_action'] ) && is_string( $post['perfcf_action'] ) ? $post['perfcf_action'] : '';
		if ( 'delete' === $what ) {
			check_admin_referer( 'perfcf_delete_field' );
			return self::delete( $post );
		}
		if ( 'settings' === $what ) {
			check_admin_referer( 'perfcf_save_settings' );
			update_option( self::KEEP_DATA, empty( $post['keep_data'] ) ? '0' : '1', false );
			return array( 'redirect' => self::url( array( 'perfcf_msg' => 'settings' ) ) );
		}
		if ( 'order' === $what ) {
			return Sorter::save( $post );
		}
		if ( 'core' === $what ) {
			check_admin_referer( 'perfcf_save_core' );
			return self::save_core( $post );
		}
		check_admin_referer( 'perfcf_save_field' );
		return self::save( $post );
	}

	/**
	 * Store the Core fields tab. A protected field set to hidden or optional is refused and nothing is stored.
	 *
	 * @param array<mixed> $post POST data.
	 * @return array<string, mixed>
	 */
	private static function save_core( array $post ): array {
		$names  = CoreFields::names();
		$rows   = isset( $post['core'] ) && is_array( $post['core'] ) ? $post['core'] : array();
		$core   = array();
		$states = array( 'required', 'optional', 'hidden' );
		foreach ( $names as $name => $label ) {
			$row   = isset( $rows[ $name ] ) && is_array( $rows[ $name ] ) ? $rows[ $name ] : array();
			$state = isset( $row['state'] ) && is_string( $row['state'] ) && in_array( $row['state'], $states, true ) ? $row['state'] : 'default';
			if ( in_array( $state, array( 'optional', 'hidden' ), true ) && ProtectedFields::is_protected( $name ) ) {
				return array(
					'tab'   => 'core',
					'error' => sprintf(
						/* translators: %s: field label, such as Country. */
						__( "%s can't be hidden or made optional: WooCommerce, payment gateways or tax calculation need it.", 'performant-checkout-fields-for-woocommerce' ),
						$label
					),
				);
			}
			$entry = array(
				'state'       => $state,
				'label'       => CoreFields::text( $row, 'label' ),
				'placeholder' => CoreFields::text( $row, 'placeholder' ),
			);
			if ( 'default' !== $state || '' !== $entry['label'] || '' !== $entry['placeholder'] ) {
				$core[ $name ] = $entry;
			}
		}
		$data         = Store::get();
		$data['core'] = $core;
		if ( ! Store::save( $data ) ) {
			return array(
				'tab'   => 'core',
				'error' => __( 'The core fields could not be saved.', 'performant-checkout-fields-for-woocommerce' ),
			);
		}
		return array(
			'redirect' => self::url(
				array(
					'tab'        => 'core',
					'perfcf_msg' => 'core',
				)
			),
		);
	}

	/**
	 * Validate and store a field.
	 *
	 * @param array<mixed> $post POST data.
	 * @return array<string, mixed>
	 */
	private static function save( array $post ): array {
		$field = Definition::validate( $post, Store::fields(), Store::deleted_keys() );
		if ( $field instanceof WP_Error ) {
			return array(
				'error'  => $field->get_error_message(),
				'input'  => $post,
				'action' => empty( $post['original_key'] ) ? 'add' : 'edit',
			);
		}
		$data   = Store::get();
		$stored = false;
		foreach ( $data['fields'] as $i => $existing ) {
			if ( isset( $existing['key'] ) && $existing['key'] === $field['key'] ) {
				$data['fields'][ $i ] = $field;
				$stored               = true;
			}
		}
		if ( ! $stored ) {
			$data['fields'][] = $field;
		}
		if ( ! Store::save( $data ) ) {
			return array(
				'error'  => __( 'The field could not be saved.', 'performant-checkout-fields-for-woocommerce' ),
				'input'  => $post,
				'action' => empty( $post['original_key'] ) ? 'add' : 'edit',
			);
		}
		return array( 'redirect' => self::url( array( 'perfcf_msg' => 'saved' ) ) );
	}

	/**
	 * Delete a field, keeping the values orders already hold.
	 *
	 * @param array<mixed> $post POST data.
	 * @return array<string, mixed>
	 */
	private static function delete( array $post ): array {
		$key = isset( $post['key'] ) && is_string( $post['key'] ) ? $post['key'] : '';
		Store::delete_field( $key );
		return array( 'redirect' => self::url( array( 'perfcf_msg' => 'deleted' ) ) );
	}

	/**
	 * A URL on this screen.
	 *
	 * @param array<string, string> $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'performant-checkout-fields-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$state = isset( $GLOBALS['perfcf_screen_state'] ) && is_array( $GLOBALS['perfcf_screen_state'] ) ? $GLOBALS['perfcf_screen_state'] : array();
		unset( $GLOBALS['perfcf_screen_state'] );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reads which view to show; nothing is changed.
		$action  = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$key     = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';
		$message = isset( $_GET['perfcf_msg'] ) && is_string( $_GET['perfcf_msg'] ) ? sanitize_key( wp_unslash( $_GET['perfcf_msg'] ) ) : '';
		// phpcs:enable

		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'core' === $tab || 'core' === ( $state['tab'] ?? '' ) ) {
			$view = array(
				'error'   => isset( $state['error'] ) && is_string( $state['error'] ) ? $state['error'] : '',
				'message' => self::message_text( $message ),
				'core'    => Store::core(),
				'names'   => CoreFields::names(),
				'lists'   => Sorter::lists(),
			);
			require __DIR__ . '/views/core-fields.php';
			require __DIR__ . '/views/diagnostics.php';
			return;
		}

		$view = array(
			'fields'  => Store::fields(),
			'error'   => isset( $state['error'] ) && is_string( $state['error'] ) ? $state['error'] : '',
			'message' => self::message_text( $message ),
			'keep'    => '1' === get_option( self::KEEP_DATA, '0' ),
			'form'    => null,
		);
		if ( isset( $state['action'], $state['input'] ) ) {
			$view['form'] = array(
				'action' => $state['action'],
				'values' => $state['input'],
			);
		} elseif ( 'add' === $action ) {
			$view['form'] = array(
				'action' => 'add',
				'values' => array(),
			);
		} elseif ( 'edit' === $action && null !== self::find( $key ) ) {
			$view['form'] = array(
				'action' => 'edit',
				'values' => array_merge( self::find( $key ), array( 'original_key' => $key ) ),
			);
		}
		require __DIR__ . '/views/added-fields.php';
		require __DIR__ . '/views/diagnostics.php';
	}

	/**
	 * The result message for a finished action.
	 *
	 * @param string $code Message code from the redirect.
	 * @return string
	 */
	private static function message_text( string $code ): string {
		$messages = array(
			'saved'    => __( 'Field saved.', 'performant-checkout-fields-for-woocommerce' ),
			'deleted'  => __( 'Field deleted. Orders keep the values already saved.', 'performant-checkout-fields-for-woocommerce' ),
			'order'    => __( 'Order saved.', 'performant-checkout-fields-for-woocommerce' ),
			'core'     => __( 'Core fields saved.', 'performant-checkout-fields-for-woocommerce' ),
			'settings' => __( 'Settings saved.', 'performant-checkout-fields-for-woocommerce' ),
		);
		return $messages[ $code ] ?? '';
	}

	/**
	 * The stored field with this key, or null.
	 *
	 * @param string $key Field key.
	 * @return array<mixed>|null
	 */
	private static function find( string $key ): ?array {
		foreach ( Store::fields() as $field ) {
			if ( isset( $field['key'] ) && $field['key'] === $key ) {
				return $field;
			}
		}
		return null;
	}
}
