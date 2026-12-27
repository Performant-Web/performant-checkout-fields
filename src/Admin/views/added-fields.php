<?php
/**
 * Template: the Added fields tab. Variables come from Screen::render().
 *
 * @package Performant\CheckoutFields
 *
 * @var array<string, mixed> $view What Screen::render() prepared: fields, error, message, keep, form.
 */

use Performant\CheckoutFields\Admin\Screen;
use Performant\CheckoutFields\Express\Guard;
use Performant\CheckoutFields\Fields\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template locals.
$perfcf_fields      = $view['fields'];
$perfcf_error       = $view['error'];
$perfcf_message     = $view['message'];
$perfcf_keep        = $view['keep'];
$perfcf_form        = $view['form'];
$perfcf_express     = Guard::warning();
$perfcf_stored_keys = array_column( $perfcf_fields, 'key' );
$perfcf_types       = array(
	'text'     => __( 'Text', 'performant-checkout-fields-for-woocommerce' ),
	'select'   => __( 'Select', 'performant-checkout-fields-for-woocommerce' ),
	'checkbox' => __( 'Checkbox', 'performant-checkout-fields-for-woocommerce' ),
	'date'     => __( 'Date', 'performant-checkout-fields-for-woocommerce' ),
	'textarea' => __( 'Textarea', 'performant-checkout-fields-for-woocommerce' ),
	'radio'    => __( 'Radio', 'performant-checkout-fields-for-woocommerce' ),
);
$perfcf_locations   = array(
	'contact' => __( 'Contact', 'performant-checkout-fields-for-woocommerce' ),
	'address' => __( 'Address', 'performant-checkout-fields-for-woocommerce' ),
	'order'   => __( 'Order information', 'performant-checkout-fields-for-woocommerce' ),
);
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Checkout fields', 'performant-checkout-fields-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( '' !== $perfcf_message ) : ?>
		<div class="notice notice-success inline" data-perfcf-notice><p><?php echo esc_html( $perfcf_message ); ?></p></div>
	<?php endif; ?>
	<?php if ( '' !== $perfcf_error ) : ?>
		<div class="notice notice-error inline" data-perfcf-notice><p><?php echo esc_html( $perfcf_error ); ?></p></div>
	<?php endif; ?>

	<?php if ( '' !== $perfcf_express ) : ?>
		<div class="notice notice-warning inline" data-perfcf-express-warning><p><?php echo esc_html( $perfcf_express ); ?></p></div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<a class="nav-tab nav-tab-active" href="<?php echo esc_url( Screen::url( array( 'tab' => 'added' ) ) ); ?>"><?php esc_html_e( 'Added fields', 'performant-checkout-fields-for-woocommerce' ); ?></a>
		<a class="nav-tab" href="<?php echo esc_url( Screen::url( array( 'tab' => 'core' ) ) ); ?>"><?php esc_html_e( 'Core fields', 'performant-checkout-fields-for-woocommerce' ); ?></a>
	</h2>

	<?php if ( is_array( $perfcf_form ) ) : ?>
		<?php
		$perfcf_v         = is_array( $perfcf_form['values'] ) ? $perfcf_form['values'] : array();
		$perfcf_editing   = 'edit' === $perfcf_form['action'];
		$perfcf_val       = static function ( $name ) use ( $perfcf_v ) {
			return isset( $perfcf_v[ $name ] ) && is_scalar( $perfcf_v[ $name ] ) ? (string) $perfcf_v[ $name ] : '';
		};
		$perfcf_options   = isset( $perfcf_v['options'] ) && is_array( $perfcf_v['options'] ) ? implode( "\n", array_map( 'strval', $perfcf_v['options'] ) ) : $perfcf_val( 'options' );
		$perfcf_key       = $perfcf_editing ? $perfcf_val( 'original_key' ) : $perfcf_val( 'key' );
		$perfcf_form_args = $perfcf_editing ? array(
			'action' => 'edit',
			'key'    => $perfcf_key,
		) : array( 'action' => 'add' );
		?>
		<form method="post" action="<?php echo esc_url( Screen::url( $perfcf_form_args ) ); ?>">
			<?php wp_nonce_field( 'perfcf_save_field' ); ?>
			<input type="hidden" name="perfcf_action" value="save">
			<?php if ( $perfcf_editing ) : ?>
				<input type="hidden" name="original_key" value="<?php echo esc_attr( $perfcf_key ); ?>">
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="perfcf-type"><?php esc_html_e( 'Type', 'performant-checkout-fields-for-woocommerce' ); ?></label></th>
					<td><select id="perfcf-type" name="type">
						<?php foreach ( $perfcf_types as $perfcf_code => $perfcf_name ) : ?>
							<option value="<?php echo esc_attr( $perfcf_code ); ?>" <?php selected( $perfcf_val( 'type' ), $perfcf_code ); ?>><?php echo esc_html( $perfcf_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'On the block checkout a radio is shown as a select, and a textarea as a one-line text field.', 'performant-checkout-fields-for-woocommerce' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="perfcf-label"><?php esc_html_e( 'Label', 'performant-checkout-fields-for-woocommerce' ); ?></label></th>
					<td><input type="text" id="perfcf-label" name="label" class="regular-text" maxlength="100" value="<?php echo esc_attr( $perfcf_val( 'label' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="perfcf-key"><?php esc_html_e( 'Key', 'performant-checkout-fields-for-woocommerce' ); ?></label></th>
					<td>
						<?php if ( $perfcf_editing ) : ?>
							<code><?php echo esc_html( $perfcf_key ); ?></code>
						<?php else : ?>
							<input type="text" id="perfcf-key" name="key" class="regular-text" maxlength="40" value="<?php echo esc_attr( $perfcf_key ); ?>">
							<p class="description"><?php esc_html_e( "Made from the label if left empty. It can't be changed later.", 'performant-checkout-fields-for-woocommerce' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="perfcf-location"><?php esc_html_e( 'Where', 'performant-checkout-fields-for-woocommerce' ); ?></label></th>
					<td><select id="perfcf-location" name="location">
						<?php foreach ( $perfcf_locations as $perfcf_code => $perfcf_name ) : ?>
							<option value="<?php echo esc_attr( $perfcf_code ); ?>" <?php selected( $perfcf_val( 'location' ), $perfcf_code ); ?>><?php echo esc_html( $perfcf_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Address fields appear in both the billing and the shipping address.', 'performant-checkout-fields-for-woocommerce' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Required', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<td><label><input type="checkbox" name="required" value="1" <?php checked( '' !== $perfcf_val( 'required' ) && '0' !== $perfcf_val( 'required' ) ); ?>> <?php esc_html_e( 'Required', 'performant-checkout-fields-for-woocommerce' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="perfcf-placeholder"><?php esc_html_e( 'Placeholder', 'performant-checkout-fields-for-woocommerce' ); ?></label></th>
					<td><input type="text" id="perfcf-placeholder" name="placeholder" class="regular-text" maxlength="100" value="<?php echo esc_attr( $perfcf_val( 'placeholder' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="perfcf-options"><?php esc_html_e( 'Options', 'performant-checkout-fields-for-woocommerce' ); ?></label></th>
					<td><textarea id="perfcf-options" name="options" rows="5" class="large-text"><?php echo esc_textarea( $perfcf_options ); ?></textarea>
					<p class="description"><?php esc_html_e( 'For select and radio fields. One per line.', 'performant-checkout-fields-for-woocommerce' ); ?></p></td>
				</tr>
				<?php require __DIR__ . '/rules-section.php'; ?>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save field', 'performant-checkout-fields-for-woocommerce' ); ?></button>
				<a class="button" href="<?php echo esc_url( Screen::url() ); ?>"><?php esc_html_e( 'Cancel', 'performant-checkout-fields-for-woocommerce' ); ?></a>
			</p>
		</form>
	<?php else : ?>
		<?php $perfcf_full = count( $perfcf_fields ) >= Store::MAX_FIELDS; ?>
		<p>
			<?php if ( $perfcf_full ) : ?>
				<?php /* translators: %d: the most added fields a store can have. */ ?>
				<?php echo esc_html( sprintf( __( 'You have %d fields, the limit. Delete one to add another.', 'performant-checkout-fields-for-woocommerce' ), Store::MAX_FIELDS ) ); ?>
			<?php else : ?>
				<a class="button button-primary" href="<?php echo esc_url( Screen::url( array( 'action' => 'add' ) ) ); ?>"><?php esc_html_e( 'Add field', 'performant-checkout-fields-for-woocommerce' ); ?></a>
			<?php endif; ?>
			<?php esc_html_e( 'A field that asks for personal data needs a reason in your privacy policy.', 'performant-checkout-fields-for-woocommerce' ); ?>
		</p>

		<?php if ( array() === $perfcf_fields ) : ?>
			<p><strong><?php esc_html_e( 'No added fields yet', 'performant-checkout-fields-for-woocommerce' ); ?></strong></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Label', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Key', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Where', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Required', 'performant-checkout-fields-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'performant-checkout-fields-for-woocommerce' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $perfcf_fields as $perfcf_field ) : ?>
					<?php
					$perfcf_fkey     = isset( $perfcf_field['key'] ) ? (string) $perfcf_field['key'] : '';
					$perfcf_edit_url = Screen::url(
						array(
							'action' => 'edit',
							'key'    => $perfcf_fkey,
						)
					);
					?>
					<tr>
						<td><?php echo esc_html( (string) ( $perfcf_field['label'] ?? '' ) ); ?>
							<?php if ( isset( $perfcf_field['condition']['field'] ) && ! in_array( $perfcf_field['condition']['field'], $perfcf_stored_keys, true ) ) : ?>
								<p class="description"><?php esc_html_e( "Its condition's field was deleted", 'performant-checkout-fields-for-woocommerce' ); ?></p>
							<?php endif; ?>
							<?php if ( isset( $perfcf_field['cart'] ) && empty( $perfcf_field['cart']['products'] ) && empty( $perfcf_field['cart']['categories'] ) ) : ?>
								<p class="description"><?php esc_html_e( 'All products and categories of its rule were deleted, so it is always shown.', 'performant-checkout-fields-for-woocommerce' ); ?></p>
							<?php endif; ?>
						</td>
						<td><code><?php echo esc_html( $perfcf_fkey ); ?></code></td>
						<td><?php echo esc_html( $perfcf_types[ $perfcf_field['type'] ?? '' ] ?? '' ); ?></td>
						<td><?php echo esc_html( $perfcf_locations[ $perfcf_field['location'] ?? '' ] ?? '' ); ?></td>
						<td><?php echo ! empty( $perfcf_field['required'] ) ? esc_html__( 'Yes', 'performant-checkout-fields-for-woocommerce' ) : esc_html__( 'No', 'performant-checkout-fields-for-woocommerce' ); ?></td>
						<td>
							<a href="<?php echo esc_url( $perfcf_edit_url ); ?>"><?php esc_html_e( 'Edit', 'performant-checkout-fields-for-woocommerce' ); ?></a>
							<form method="post" action="<?php echo esc_url( Screen::url() ); ?>" style="display:inline">
								<?php wp_nonce_field( 'perfcf_delete_field' ); ?>
								<input type="hidden" name="perfcf_action" value="delete">
								<input type="hidden" name="key" value="<?php echo esc_attr( $perfcf_fkey ); ?>">
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'performant-checkout-fields-for-woocommerce' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( Screen::url() ); ?>">
			<?php wp_nonce_field( 'perfcf_save_settings' ); ?>
			<input type="hidden" name="perfcf_action" value="settings">
			<p>
				<label><input type="checkbox" name="keep_data" value="1" <?php checked( $perfcf_keep ); ?>> <?php esc_html_e( 'Keep data on uninstall', 'performant-checkout-fields-for-woocommerce' ); ?></label><br>
				<span class="description"><?php esc_html_e( 'When ticked, deleting the plugin keeps your fields and the values on orders.', 'performant-checkout-fields-for-woocommerce' ); ?></span>
			</p>
			<p class="submit"><button type="submit" class="button"><?php esc_html_e( 'Save settings', 'performant-checkout-fields-for-woocommerce' ); ?></button></p>
		</form>
	<?php endif; ?>
</div>
