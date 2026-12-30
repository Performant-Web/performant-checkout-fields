import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// F15 on the block checkout (SPEC §12): "Tax ID" is shown and required only when "Customer type" is Business.
const FIELDS = {
	fields: [
		{ key: 'customer_type', type: 'select', label: 'Customer type', location: 'order', required: false, placeholder: '', options: [ 'Private', 'Business' ] },
		{
			key: 'tax_id',
			type: 'text',
			label: 'Tax ID',
			location: 'order',
			required: true,
			placeholder: '',
			options: [],
			condition: { field: 'customer_type', test: 'is', value: 'Business' },
		},
	],
	core: {},
};
const OPTIONS = [ 'woocommerce_cheque_settings', 'woocommerce_coming_soon', 'woocommerce_default_country' ];
const saved: Record< string, string > = {};
let productId = 0;

/** One shell word, single-quoted. */
function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'Block checkout conditions', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		wpCli( 'option delete perfcf_fields' );
		setOption( 'perfcf_fields', JSON.stringify( FIELDS ) );
		setOption( 'woocommerce_cheque_settings', JSON.stringify( { enabled: 'yes', title: 'Check payments' } ) );
		setOption( 'woocommerce_coming_soon', '"no"' );
		setOption( 'woocommerce_default_country', '"GB"' );
		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Block conditions test product', type: 'simple', regular_price: '10', virtual: true },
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

	test( 'Tax ID shows and is required only for Business', async ( { page } ) => {
		await page.goto( `/?add-to-cart=${ productId }` );
		const pageId = wpCli( 'option get woocommerce_checkout_page_id' ).trim();
		await page.goto( `/?page_id=${ pageId }` );

		await expect( page.getByLabel( 'Customer type' ) ).toBeVisible();
		await expect( page.getByLabel( 'Tax ID' ) ).toHaveCount( 0 );

		await page.getByLabel( 'Email address' ).fill( 'shopper@example.com' );
		await page.getByLabel( 'First name' ).fill( 'Sam' );
		await page.getByLabel( 'Last name' ).fill( 'Shopper' );
		await page.getByLabel( 'Address', { exact: true } ).fill( '1 High Street' );
		await page.getByLabel( 'City' ).fill( 'London' );
		await page.getByLabel( 'Postcode' ).fill( 'SW1A 1AA' );

		const placeOrder = page.getByRole( 'button', { name: 'Place Order' } );
		await page.getByLabel( 'Customer type' ).selectOption( 'Business' );
		await expect( page.getByLabel( 'Tax ID' ) ).toBeVisible();
		await placeOrder.click();
		await expect( page.locator( '.wc-block-components-validation-error' ).first() ).toBeVisible();
		await expect( page ).not.toHaveURL( /order-received/ );

		await page.getByLabel( 'Customer type' ).selectOption( 'Private' );
		await expect( page.getByLabel( 'Tax ID' ) ).toHaveCount( 0 );
		await placeOrder.click();
		await page.waitForURL( /order-received\/(\d+)/, { timeout: 30_000 } );
	} );
} );
