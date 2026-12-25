<?php
/**
 * Uninstall: removes our two options from each site, unless that site ticked "Keep data" (SPEC §14, F11).
 * WooCommerce's own field settings are never touched: we only filter them.
 *
 * @package Performant\CheckoutFields
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Our order meta (_perfcf_*, batched by 500 orders) is removed here by the Milestone 5 uninstall issue.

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
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
