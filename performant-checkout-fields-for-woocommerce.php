<?php
/**
 * Plugin Name:       Performant Checkout Fields for WooCommerce
 * Description:       Add, remove, require and reorder checkout fields. Works in the classic checkout and, where WooCommerce allows, the block checkout.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.4.1
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-checkout-fields-for-woocommerce
 *
 * @package Performant\CheckoutFields
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFCF_VERSION', '0.1.0' );
define( 'PERFCF_FILE', __FILE__ );
define( 'PERFCF_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\CheckoutFields\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\CheckoutFields\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\CheckoutFields\Autoloader::register( __DIR__ . '/src' );
require_once __DIR__ . '/src/functions.php';

add_action( 'plugins_loaded', array( Performant\CheckoutFields\Plugin::class, 'boot' ) );
