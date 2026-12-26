import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// The shopper's main flow on the block checkout (SPEC §12 P1, P4; F3, F6): a guest sees a required and an
// optional added field, no phone field, gets WooCommerce's error for the empty required one, then places the order.
const FIELDS = {
	fields: [
		{ key: 'po_number', type: 'text', label: 'PO number', location: 'order', required: true, placeholder: '', options: [] },
		{ key: 'gift_note', type: 'text', label: 'Gift note', location: 'order', required: false, placeholder: '', options: [] },
	],
	core: { phone: { state: 'hidden', label: '', placeholder: '' } },
};

// Options this spec changes, restored afterwards. WooCommerce's own default checkout page is a block checkout.
const OPTIONS = [ 'woocommerce_cheque_settings', 'woocommerce_coming_soon', 'woocommerce_default_country' ];

let productId = 0;
const saved: Record< string, string > = {};

/** One shell word, single-quoted. */
function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'Block checkout', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		wpCli( 'option delete perfcf_fields' );
		setOption( 'perfcf_fields', JSON.stringify( FIELDS ) );
		setOption( 'woocommerce_cheque_settings', JSON.stringify( { enabled: 'yes', title: 'Check payments' } ) );
		setOption( 'woocommerce_coming_soon', '"no"' );
		// The shopper's country starts as the store's: GB has a postcode and no required state.
		setOption( 'woocommerce_default_country', '"GB"' );

		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Block checkout test product', type: 'simple', regular_price: '10', virtual: true },
		} );
		productId = product.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'option delete perfcf_fields' );
		for ( const name of OPTIONS ) {
			if ( saved[ name ] && 'false' !== saved[ name ] ) {
				setOption( name, saved[ name ] );
			} else {
				wpCli( `option delete ${ name }` );
			}
		}
		if ( productId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ productId }`, params: { force: true } } );
		}
	} );

	test( 'a guest sees the fields, no phone, the required error, then places the order', async ( { page } ) => {
		await page.goto( `/?add-to-cart=${ productId }` );
		const pageId = wpCli( 'option get woocommerce_checkout_page_id' ).trim();
		await page.goto( `/?page_id=${ pageId }` );

		await expect( page.getByLabel( 'PO number' ) ).toBeVisible();
		await expect( page.getByLabel( 'Gift note' ) ).toBeVisible();
		await expect( page.getByLabel( /^Phone/ ) ).toHaveCount( 0 );

		await page.getByLabel( 'Email address' ).fill( 'shopper@example.com' );
		await page.getByLabel( 'First name' ).fill( 'Sam' );
		await page.getByLabel( 'Last name' ).fill( 'Shopper' );
		await page.getByLabel( 'Address', { exact: true } ).fill( '1 High Street' );
		await page.getByLabel( 'City' ).fill( 'London' );
		await page.getByLabel( 'Postcode' ).fill( 'SW1A 1AA' );

		const placeOrder = page.getByRole( 'button', { name: 'Place Order' } );
		await placeOrder.click();
		await expect( page.locator( '.wc-block-components-validation-error' ).first() ).toBeVisible();
		await expect( page ).not.toHaveURL( /order-received/ );

		await page.getByLabel( 'PO number' ).fill( 'PO-1234' );
		await placeOrder.click();
		await page.waitForURL( /order-received\/(\d+)/, { timeout: 30_000 } ).catch( async () => {
			const texts = await page.locator( '[role="alert"], .wc-block-components-validation-error' ).allInnerTexts();
			throw new Error( `The order was not placed: ${ texts.join( ' | ' ) }` );
		} );

		const orderId = /order-received\/(\d+)/.exec( page.url() )![ 1 ];
		const meta = wpCli( `eval 'echo wp_json_encode( wc_get_order( ${ orderId } )->get_meta( "_wc_other/perfcf/po_number" ) );'` );
		expect( meta.trim() ).toBe( '"PO-1234"' );
		const labels = wpCli( `eval 'echo wp_json_encode( wc_get_order( ${ orderId } )->get_meta( "_perfcf_labels" ) );'` );
		expect( labels.trim() ).toBe( '{"po_number":"PO number"}' );
	} );
} );
