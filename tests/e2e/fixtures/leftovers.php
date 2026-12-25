<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\CheckoutFields
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfcf_like  = '%' . $wpdb->esc_like( 'perfcf' ) . '%';
$perfcf_found = array();
$perfcf_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfcf_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfcf_found[] = $where . ':' . $name;
	}
};

$perfcf_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfcf_sites as $perfcf_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfcf_site );
	}
	$perfcf_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfcf_like ) );
	$perfcf_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfcf_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfcf_hooks ) {
		foreach ( array_keys( (array) $perfcf_hooks ) as $perfcf_hook ) {
			if ( false !== strpos( (string) $perfcf_hook, 'perfcf' ) ) {
				$perfcf_found[] = 'cron:' . $perfcf_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfcf_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfcf' ) . '%' ) );
	$perfcf_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfcf_groups ) ) ) ) {
		$perfcf_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfcf_groups} WHERE slug LIKE %s", $perfcf_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfcf_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfcf_like ) );
}
$perfcf_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfcf_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfcf*' ) as $perfcf_path ) {
	$perfcf_found[] = 'uploads:' . basename( (string) $perfcf_path );
}

$perfcf_found = array_values( array_unique( $perfcf_found ) );
sort( $perfcf_found );
echo wp_json_encode( $perfcf_found );
