<?php
/**
 * Test-only mail logger (QUALITY §3 `no-email.spec`, the pilot plugins).
 * tests/ never ships (.distignore).
 *
 * tests/e2e/org/no-email.spec.ts copies this file into the tests site's wp-content/mu-plugins
 * and removes it, and its log, afterwards. On `pre_wp_mail` it records the file that called
 * wp_mail() (relative to wp-content), then returns false, so no mail leaves the sandbox. One
 * JSON object per line in wp-content/perfcf-mail.jsonl.
 *
 * @package Performant\CheckoutFields
 */

add_filter(
	'pre_wp_mail',
	static function ( $preempt ) {
		$caller = '';
		$content = wp_normalize_path( WP_CONTENT_DIR ) . '/';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- naming the caller is this logger's job.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			// Each frame's file is where that function was called from: the wp_mail frame's file is wp_mail's direct caller.
			if ( 'wp_mail' === ( $frame['function'] ?? '' ) ) {
				$file   = wp_normalize_path( (string) ( $frame['file'] ?? '' ) );
				$caller = str_starts_with( $file, $content ) ? substr( $file, strlen( $content ) ) : $file;
				break;
			}
		}
		$line = array( 'caller' => $caller );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
		file_put_contents( WP_CONTENT_DIR . '/perfcf-mail.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
		return false;
	},
	PHP_INT_MAX,
	2
);
