import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// The shopper's main flow on the classic checkout (SPEC §12 P1, F5): a guest sees the required error for an
// added field left empty, then places the order with a value, which the order's meta holds.
const FIELDS = {
	fields: [
		{ key: 'po_number', type: 'text', label: 'PO number', location: 'order', required: true, placeholder: '', options: [] },
		{ key: 'gift_note', type: 'text', label: 'Gift note', location: 'contact', required: false, placeholder: '', options: [] },
	],
};

// Options this spec changes, restored afterwards.
const OPTIONS = [ 'woocommerce_checkout_page_id', 'woocommerce_cheque_settings', 'woocommerce_coming_soon' ];

let productId = 0;
let pageId = 0;
let checkoutUrl = '';
const saved: Record< string, string > = {};

/** One shell word, single-quoted. */
function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'Classic checkout', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		// A clean set of fields, whatever earlier runs left behind.
		wpCli( 'option delete perfcf_fields' );
		setOption( 'perfcf_fields', JSON.stringify( FIELDS ) );
		setOption( 'woocommerce_cheque_settings', JSON.stringify( { enabled: 'yes', title: 'Check payments' } ) );
		setOption( 'woocommerce_coming_soon', '"no"' );

		const page = await requestUtils.createPage( { title: 'Classic checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		wpCli( `option update woocommerce_checkout_page_id ${ page.id }` );
		checkoutUrl = page.link;
		pageId = page.id;

		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Checkout fields test product', type: 'simple', regular_price: '10', virtual: true },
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
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
	} );

	test( 'a guest sees the required error, then places the order with the value stored', async ( { page } ) => {
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( checkoutUrl );

		await page.evaluate( () => {
			const jq = ( window as unknown as { jQuery: ( s: string ) => { val: ( v: string ) => { trigger: ( e: string ) => void } } } ).jQuery;
			jq( '#billing_country' ).val( 'GB' ).trigger( 'change' );
		} );
		await page.fill( '#billing_first_name', 'Sam' );
		await page.fill( '#billing_last_name', 'Shopper' );
		await page.fill( '#billing_address_1', '1 High Street' );
		await page.fill( '#billing_city', 'London' );
		await page.fill( '#billing_postcode', 'SW1A 1AA' );
		if ( await page.locator( '#billing_phone' ).isVisible() ) {
			await page.fill( '#billing_phone', '02079460000' );
		}
		await page.fill( '#billing_email', 'shopper@example.com' );
		await expect( page.locator( '#perfcf_gift_note' ) ).toBeVisible();
		await expect( page.locator( '#payment_method_cheque' ) ).toBeAttached();

		await page.locator( '#place_order' ).click();
		const errors = page.locator( '.woocommerce-error, .woocommerce-NoticeGroup-checkout' );
		await expect( errors ).toContainText( 'PO number is a required field.' );
		await expect( page ).not.toHaveURL( /order-received/ );

		await page.fill( '#perfcf_po_number', 'PO-1234' );
		await page.locator( '#place_order' ).click();
		await expect( page ).toHaveURL( /order-received\/(\d+)/, { timeout: 30_000 } );

		const orderId = /order-received\/(\d+)/.exec( page.url() )![ 1 ];
		const meta = wpCli( `eval 'echo wp_json_encode( wc_get_order( ${ orderId } )->get_meta( "_perfcf_po_number" ) );'` );
		expect( meta.trim() ).toBe( '"PO-1234"' );
	} );
} );
