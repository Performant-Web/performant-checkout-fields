<?php
/**
 * Template: the "Show this field" row of the add and edit form (F12, F13). Included by added-fields.php.
 *
 * @package Performant\CheckoutFields
 *
 * @var array<mixed>    $perfcf_v       Values of the form (posted or stored).
 * @var array<mixed>    $perfcf_fields  Stored added fields.
 * @var string          $perfcf_key     Key of the field being edited, or what was typed.
 * @var bool            $perfcf_editing Whether this is the edit form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template locals.
$perfcf_posted      = isset( $perfcf_v['show'] );
$perfcf_cond        = isset( $perfcf_v['condition'] ) && is_array( $perfcf_v['condition'] ) ? $perfcf_v['condition'] : array();
$perfcf_cart        = isset( $perfcf_v['cart'] ) && is_array( $perfcf_v['cart'] ) ? $perfcf_v['cart'] : array();
$perfcf_cond_on     = $perfcf_posted ? ! empty( $perfcf_v['condition_on'] ) : ! empty( $perfcf_cond );
$perfcf_cart_on     = $perfcf_posted ? ! empty( $perfcf_v['cart_on'] ) : ! empty( $perfcf_cart );
$perfcf_when        = $perfcf_posted ? 'when' === $perfcf_v['show'] : ( $perfcf_cond_on || $perfcf_cart_on );
$perfcf_cval        = static function ( $name ) use ( $perfcf_cond ) {
	return isset( $perfcf_cond[ $name ] ) && is_scalar( $perfcf_cond[ $name ] ) ? (string) $perfcf_cond[ $name ] : '';
};
$perfcf_ids         = static function ( $name ) use ( $perfcf_cart ) {
	$list = isset( $perfcf_cart[ $name ] ) && is_array( $perfcf_cart[ $name ] ) ? $perfcf_cart[ $name ] : array();
	return array_values( array_unique( array_filter( array_map( 'absint', array_filter( $list, 'is_scalar' ) ) ) ) );
};
$perfcf_product_ids = $perfcf_ids( 'products' );
$perfcf_cat_ids     = $perfcf_ids( 'categories' );

// Sources: other fields that are always shown, in stored order.
$perfcf_sources = array_filter(
	$perfcf_fields,
	static function ( $field ) use ( $perfcf_key ) {
		return isset( $field['key'] ) && $field['key'] !== $perfcf_key && ! isset( $field['condition'] ) && ! isset( $field['cart'] );
	}
);
$perfcf_tests   = array(
	'is'          => __( 'is', 'performant-checkout-fields-for-woocommerce' ),
	'is_not'      => __( 'is not', 'performant-checkout-fields-for-woocommerce' ),
	'any'         => __( 'has any value', 'performant-checkout-fields-for-woocommerce' ),
	'empty'       => __( 'is empty', 'performant-checkout-fields-for-woocommerce' ),
	'checked'     => __( 'is checked', 'performant-checkout-fields-for-woocommerce' ),
	'not_checked' => __( 'is not checked', 'performant-checkout-fields-for-woocommerce' ),
);
$perfcf_cats    = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'fields'     => 'id=>name',
	)
);
$perfcf_cats    = is_array( $perfcf_cats ) ? $perfcf_cats : array();
if ( $perfcf_product_ids ) {
	_prime_post_caches( $perfcf_product_ids, false, false );
}
// The note shows unless the saved rule is enforced on the block checkout. With no saved rule, the owner may still pick a kind the document lacks.
$perfcf_stored = null;
foreach ( $perfcf_fields as $perfcf_candidate ) {
	if ( $perfcf_editing && isset( $perfcf_candidate['key'] ) && $perfcf_candidate['key'] === $perfcf_key ) {
		$perfcf_stored = $perfcf_candidate;
	}
}
if ( is_array( $perfcf_stored ) && ( isset( $perfcf_stored['condition'] ) || isset( $perfcf_stored['cart'] ) ) ) {
	$perfcf_show_note = ! \Performant\CheckoutFields\Blocks\Register::enforced( $perfcf_stored, $perfcf_fields );
} else {
	$perfcf_show_note = array() !== array_diff( array( 'value_contact', 'value_address', 'value_order', 'product_ids', 'category_ids' ), array_keys( \Performant\CheckoutFields\Blocks\Register::DOCUMENT_PATHS ) );
}
?>
<tr>
	<th scope="row"><?php esc_html_e( 'Show this field', 'performant-checkout-fields-for-woocommerce' ); ?></th>
	<td>
		<p><label><input type="radio" name="show" value="always" <?php checked( ! $perfcf_when ); ?>> <?php esc_html_e( 'Always', 'performant-checkout-fields-for-woocommerce' ); ?></label></p>
		<p><label><input type="radio" name="show" value="when" <?php checked( $perfcf_when ); ?>> <?php esc_html_e( 'Only when…', 'performant-checkout-fields-for-woocommerce' ); ?></label></p>

		<p><label><input type="checkbox" name="condition_on" value="1" <?php checked( $perfcf_cond_on ); ?>> <?php esc_html_e( 'another field…', 'performant-checkout-fields-for-woocommerce' ); ?></label></p>
		<?php if ( array() === $perfcf_sources ) : ?>
			<p class="description"><?php esc_html_e( 'Add another field first', 'performant-checkout-fields-for-woocommerce' ); ?></p>
		<?php else : ?>
			<p>
				<select name="condition[field]" aria-label="<?php esc_attr_e( 'Field', 'performant-checkout-fields-for-woocommerce' ); ?>">
					<?php foreach ( $perfcf_sources as $perfcf_source ) : ?>
						<option value="<?php echo esc_attr( (string) $perfcf_source['key'] ); ?>" <?php selected( $perfcf_cval( 'field' ), $perfcf_source['key'] ); ?>><?php echo esc_html( (string) ( $perfcf_source['label'] ?? $perfcf_source['key'] ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="condition[test]" aria-label="<?php esc_attr_e( 'Test', 'performant-checkout-fields-for-woocommerce' ); ?>">
					<?php foreach ( $perfcf_tests as $perfcf_code => $perfcf_name ) : ?>
						<option value="<?php echo esc_attr( $perfcf_code ); ?>" <?php selected( $perfcf_cval( 'test' ), $perfcf_code ); ?>><?php echo esc_html( $perfcf_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="condition[value]" maxlength="100" aria-label="<?php esc_attr_e( 'Value', 'performant-checkout-fields-for-woocommerce' ); ?>" value="<?php echo esc_attr( $perfcf_cval( 'value' ) ); ?>">
			</p>
			<p class="description"><?php esc_html_e( 'For a select or radio field, type one of its options.', 'performant-checkout-fields-for-woocommerce' ); ?></p>
		<?php endif; ?>

		<p><label><input type="checkbox" name="cart_on" value="1" <?php checked( $perfcf_cart_on ); ?>> <?php esc_html_e( 'the cart has…', 'performant-checkout-fields-for-woocommerce' ); ?></label></p>
		<p>
			<select class="wc-product-search" multiple="multiple" style="min-width:300px" name="cart[products][]" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'performant-checkout-fields-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products" data-exclude_type="variation">
				<?php foreach ( $perfcf_product_ids as $perfcf_pid ) : ?>
					<?php $perfcf_post = get_post( $perfcf_pid ); ?>
					<?php if ( $perfcf_post ) : ?>
						<option value="<?php echo esc_attr( (string) $perfcf_pid ); ?>" selected="selected"><?php echo esc_html( get_the_title( $perfcf_post ) ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<select class="wc-enhanced-select" multiple="multiple" style="min-width:300px" name="cart[categories][]" data-placeholder="<?php esc_attr_e( 'Choose categories…', 'performant-checkout-fields-for-woocommerce' ); ?>">
				<?php foreach ( $perfcf_cats as $perfcf_cat_id => $perfcf_cat_name ) : ?>
					<option value="<?php echo esc_attr( (string) $perfcf_cat_id ); ?>" <?php selected( in_array( (int) $perfcf_cat_id, $perfcf_cat_ids, true ) ); ?>><?php echo esc_html( $perfcf_cat_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Up to 20 products and categories.', 'performant-checkout-fields-for-woocommerce' ); ?></p>
		<?php if ( $perfcf_show_note ) : ?>
			<p class="description"><?php esc_html_e( 'On the block checkout this field is always shown and never required', 'performant-checkout-fields-for-woocommerce' ); ?></p>
		<?php endif; ?>
	</td>
</tr>
