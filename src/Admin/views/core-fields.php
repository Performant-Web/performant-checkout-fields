<?php
/**
 * Template: the Core fields tab. Variables come from Screen::render().
 *
 * @package Performant\CheckoutFields
 *
 * @var array<string, mixed> $view What Screen::render() prepared: error, message, core, names.
 */

use Performant\CheckoutFields\Admin\CoreFields;
use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Fields\ProtectedFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template locals.
$perfcf_states = array(
	'default'  => __( 'WooCommerce default', 'performant-checkout-fields-for-woocommerce' ),
	'required' => __( 'Required', 'performant-checkout-fields-for-woocommerce' ),
	'optional' => __( 'Optional', 'performant-checkout-fields-for-woocommerce' ),
	'hidden'   => __( 'Hidden', 'performant-checkout-fields-for-woocommerce' ),
);
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( '' !== $view['message'] ) : ?>
		<div class="notice notice-success inline" data-perfcf-notice><p><?php echo esc_html( $view['message'] ); ?></p></div>
	<?php endif; ?>
	<?php if ( '' !== $view['error'] ) : ?>
		<div class="notice notice-error inline" data-perfcf-notice><p><?php echo esc_html( $view['error'] ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<a class="nav-tab" href="<?php echo esc_url( Screen::url( array( 'tab' => 'added' ) ) ); ?>"><?php esc_html_e( 'Added fields', 'performant-checkout-fields-for-woocommerce' ); ?></a>
		<a class="nav-tab nav-tab-active" href="<?php echo esc_url( Screen::url( array( 'tab' => 'core' ) ) ); ?>"><?php esc_html_e( 'Core fields', 'performant-checkout-fields-for-woocommerce' ); ?></a>
	</h2>

	<form method="post" action="<?php echo esc_url( Screen::url( array( 'tab' => 'core' ) ) ); ?>">
		<?php wp_nonce_field( 'perfcf_save_core' ); ?>
		<input type="hidden" name="perfcf_action" value="core">
		<table class="widefat striped" id="perfcf-core-fields">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Field', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Classic checkout', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Label', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Placeholder', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Block checkout', 'performant-checkout-fields-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $view['names'] as $perfcf_name => $perfcf_title ) : ?>
				<?php
				$perfcf_set       = isset( $view['core'][ $perfcf_name ] ) && is_array( $view['core'][ $perfcf_name ] ) ? $view['core'][ $perfcf_name ] : array();
				$perfcf_state     = isset( $perfcf_set['state'] ) ? $perfcf_set['state'] : 'default';
				$perfcf_protected = ProtectedFields::is_protected( $perfcf_name );
				?>
				<tr data-perfcf-core="<?php echo esc_attr( $perfcf_name ); ?>">
					<th scope="row"><?php echo esc_html( $perfcf_title ); ?></th>
					<td>
						<select name="core[<?php echo esc_attr( $perfcf_name ); ?>][state]" aria-label="<?php echo esc_attr( $perfcf_title ); ?>">
							<?php foreach ( $perfcf_states as $perfcf_code => $perfcf_text ) : ?>
								<option value="<?php echo esc_attr( $perfcf_code ); ?>" <?php selected( $perfcf_state, $perfcf_code ); ?> <?php disabled( $perfcf_protected && in_array( $perfcf_code, array( 'optional', 'hidden' ), true ) ); ?>><?php echo esc_html( $perfcf_text ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( $perfcf_protected ) : ?>
							<span class="description" data-perfcf-locked><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php echo esc_html( ProtectedFields::reason() ); ?></span>
						<?php endif; ?>
					</td>
					<td><input type="text" maxlength="100" name="core[<?php echo esc_attr( $perfcf_name ); ?>][label]" value="<?php echo esc_attr( isset( $perfcf_set['label'] ) ? $perfcf_set['label'] : '' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name. */ __( '%s label', 'performant-checkout-fields-for-woocommerce' ), $perfcf_title ) ); ?>"></td>
					<td><input type="text" maxlength="100" name="core[<?php echo esc_attr( $perfcf_name ); ?>][placeholder]" value="<?php echo esc_attr( isset( $perfcf_set['placeholder'] ) ? $perfcf_set['placeholder'] : '' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name. */ __( '%s placeholder', 'performant-checkout-fields-for-woocommerce' ), $perfcf_title ) ); ?>"></td>
					<td>
						<?php if ( in_array( $perfcf_name, CoreFields::BLOCK_CHANGEABLE, true ) ) : ?>
							<?php esc_html_e( 'Uses the classic setting', 'performant-checkout-fields-for-woocommerce' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Not changeable on the block checkout', 'performant-checkout-fields-for-woocommerce' ); ?>
							(<a href="<?php echo esc_url( CoreFields::LINK ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'why', 'performant-checkout-fields-for-woocommerce' ); ?></a>)
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'WooCommerce already skips the shipping fields for orders with only virtual products.', 'performant-checkout-fields-for-woocommerce' ); ?></p>
		<p class="description"><?php esc_html_e( 'On the block checkout, fields added in Address appear at the end of the address forms, fields in Contact after the email, and the order of fields inside one place follows the order they were added. Move the Order information block with the block editor.', 'performant-checkout-fields-for-woocommerce' ); ?></p>
		<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save core fields', 'performant-checkout-fields-for-woocommerce' ); ?></button></p>
	</form>

	<h2><?php esc_html_e( 'Order on the classic checkout', 'performant-checkout-fields-for-woocommerce' ); ?></h2>
	<noscript><p class="description"><?php esc_html_e( 'Reordering needs JavaScript.', 'performant-checkout-fields-for-woocommerce' ); ?></p></noscript>
	<form method="post" class="perfcf-sort-form hide-if-no-js" action="<?php echo esc_url( Screen::url( array( 'tab' => 'core' ) ) ); ?>">
		<?php wp_nonce_field( 'perfcf_save_order' ); ?>
		<input type="hidden" name="perfcf_action" value="order">
		<?php
		$perfcf_headings = array(
			'billing'  => __( 'Billing', 'performant-checkout-fields-for-woocommerce' ),
			'shipping' => __( 'Shipping', 'performant-checkout-fields-for-woocommerce' ),
			'order'    => __( 'Order notes', 'performant-checkout-fields-for-woocommerce' ),
		);
		foreach ( $perfcf_headings as $perfcf_section => $perfcf_heading ) :
			?>
			<h3><?php echo esc_html( $perfcf_heading ); ?></h3>
			<ul class="perfcf-sort-list" data-perfcf-section="<?php echo esc_attr( $perfcf_section ); ?>">
			<?php foreach ( $view['lists'][ $perfcf_section ] as $perfcf_key => $perfcf_label ) : ?>
				<li data-perfcf-key="<?php echo esc_attr( $perfcf_key ); ?>">
					<input type="hidden" name="order[<?php echo esc_attr( $perfcf_section ); ?>][]" value="<?php echo esc_attr( $perfcf_key ); ?>">
					<span class="perfcf-handle dashicons dashicons-menu" aria-hidden="true"></span>
					<span class="perfcf-label"><?php echo esc_html( $perfcf_label ); ?></span>
					<button type="button" class="button-link perfcf-move" data-dir="up"><?php esc_html_e( 'Move up', 'performant-checkout-fields-for-woocommerce' ); ?></button>
					<button type="button" class="button-link perfcf-move" data-dir="down"><?php esc_html_e( 'Move down', 'performant-checkout-fields-for-woocommerce' ); ?></button>
				</li>
			<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>
		<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save order', 'performant-checkout-fields-for-woocommerce' ); ?></button></p>
	</form>
</div>
