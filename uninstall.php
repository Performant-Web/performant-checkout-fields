<?php
/**
 * Uninstall: removes our two options and our order meta from each site, unless that site ticked "Keep data"
 * (SPEC §14, F11). WooCommerce's own field settings are never touched: we only filter them.
 * Order meta is removed only when WooCommerce is loaded at uninstall; without it, the order meta stays.
 *
 * @package Performant\CheckoutFields
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Lifecycle is PHP 8 code: load it only where the plugin itself could run.
$perfcf_orders = function_exists( 'wc_get_orders' ) && version_compare( PHP_VERSION, '8.0', '>=' );
if ( $perfcf_orders ) {
	require_once __DIR__ . '/src/Lifecycle.php';
}

$perfcf_sites = is_multisite() ? get_sites(
	array(
		'fields'  => 'ids',
		'number'  => 0,
		'orderby' => 'id',
		'order'   => 'ASC',
	)
) : array( get_current_blog_id() );

foreach ( $perfcf_sites as $perfcf_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfcf_site );
	}
	// Each site's own "Keep data" decides for that site.
	if ( ! get_option( 'perfcf_keep_data' ) ) {
		delete_option( 'perfcf_fields' );
		delete_option( 'perfcf_keep_data' );
		if ( $perfcf_orders ) {
			Performant\CheckoutFields\Lifecycle::delete_order_meta();
		}
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
