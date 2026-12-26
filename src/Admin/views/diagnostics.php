<?php
/**
 * The Diagnostics block at the foot of both tabs.
 *
 * @package Performant\CheckoutFields
 */

use Performant\CheckoutFields\Health\Diagnostics;

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Diagnostics', 'performant-checkout-fields-for-woocommerce' ); ?></h2>
<p class="description"><?php esc_html_e( 'Paste this when you ask for help. It holds versions and field settings only; nothing is sent anywhere.', 'performant-checkout-fields-for-woocommerce' ); ?></p>
<p>
	<label class="screen-reader-text" for="perfcf-diagnostics"><?php esc_html_e( 'Diagnostics', 'performant-checkout-fields-for-woocommerce' ); ?></label>
	<textarea id="perfcf-diagnostics" class="large-text code" rows="10" readonly><?php echo esc_textarea( Diagnostics::text() ); ?></textarea>
</p>
<p class="hide-if-no-js">
	<button type="button" class="button" id="perfcf-copy"><?php esc_html_e( 'Copy diagnostics', 'performant-checkout-fields-for-woocommerce' ); ?></button>
	<span id="perfcf-copied" role="status"></span>
</p>
