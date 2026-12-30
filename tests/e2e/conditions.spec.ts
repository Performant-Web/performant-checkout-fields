import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

// The conditions flow (SPEC §12 F12): the owner builds "Tax ID, shown only when Customer type is Business" in the
// Added fields form; a guest on the classic checkout sees it appear without a navigation, and on the block checkout
// the block checkout rule is in block-conditions.spec.ts.
const OPTIONS = [ 'woocommerce_checkout_page_id', 'woocommerce_cheque_settings', 'woocommerce_coming_soon', 'woocommerce_default_country' ];
const saved: Record< string, string > = {};
let productId = 0;
let classicId = 0;
let blockId = 0;

/** One shell word, single-quoted. */
function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

test.describe( 'Conditions', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		wpCli( 'option delete perfcf_fields' );
		setOption( 'woocommerce_cheque_settings', JSON.stringify( { enabled: 'yes', title: 'Check payments' } ) );
		setOption( 'woocommerce_coming_soon', '"no"' );
		setOption( 'woocommerce_default_country', '"GB"' );
		const classic = await requestUtils.createPage( { title: 'Conditions classic checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		const block = await requestUtils.createPage( {
			title: 'Conditions block checkout',
			content: '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout is-loading"></div><!-- /wp:woocommerce/checkout -->',
			status: 'publish',
		} );
		classicId = classic.id;
		blockId = block.id;
		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Conditions test product', type: 'simple', regular_price: '10', virtual: true },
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
		for ( const id of [ classicId, blockId ].filter( Boolean ) ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } );
		}
	} );

	test( 'a field shown only for Business appears and hides on the classic checkout', async ( { page, browser } ) => {
		await page.goto( OUR_SCREEN! );
		await page.getByRole( 'link', { name: 'Add field' } ).click();
		await page.getByLabel( 'Type' ).selectOption( 'select' );
		await page.getByLabel( 'Label' ).fill( 'Customer type' );
		await page.getByLabel( 'Key' ).fill( 'customer_type' );
		await page.getByLabel( 'Where' ).selectOption( 'contact' );
		await page.getByLabel( 'Options' ).fill( 'Private\nBusiness' );
		await page.getByRole( 'button', { name: 'Save field' } ).click();
		await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field saved.' );

		await page.getByRole( 'link', { name: 'Add field' } ).click();
		await page.getByLabel( 'Label' ).fill( 'Tax ID' );
		await page.getByLabel( 'Key' ).fill( 'tax_id' );
		await page.getByLabel( 'Where' ).selectOption( 'contact' );
		await page.getByLabel( 'Required', { exact: true } ).check();
		await page.getByLabel( 'Only when…' ).check();
		await page.getByLabel( 'another field…' ).check();
		await page.getByLabel( 'Field', { exact: true } ).selectOption( 'customer_type' );
		await page.getByLabel( 'Test', { exact: true } ).selectOption( 'is' );
		await page.getByLabel( 'Value', { exact: true } ).fill( 'Business' );
		await page.getByRole( 'button', { name: 'Save field' } ).click();
		await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field saved.' );

		const guest = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await guest.newPage();
		wpCli( `option update woocommerce_checkout_page_id ${ classicId }` );
		await shopper.goto( `/?add-to-cart=${ productId }` );
		await shopper.goto( `/?page_id=${ classicId }` );
		await shopper.evaluate( () => {
			const jq = ( window as unknown as { jQuery: ( s: string ) => { val: ( v: string ) => { trigger: ( e: string ) => void } } } ).jQuery;
			jq( '#billing_country' ).val( 'GB' ).trigger( 'change' );
		} );
		await shopper.fill( '#billing_first_name', 'Sam' );
		await shopper.fill( '#billing_last_name', 'Shopper' );
		await shopper.fill( '#billing_address_1', '1 High Street' );
		await shopper.fill( '#billing_city', 'London' );
		await shopper.fill( '#billing_postcode', 'SW1A 1AA' );
		if ( await shopper.locator( '#billing_phone' ).isVisible() ) {
			await shopper.fill( '#billing_phone', '02079460000' );
		}
		await shopper.fill( '#billing_email', 'shopper@example.com' );

		const taxId = shopper.locator( '#perfcf_tax_id' );
		const url = shopper.url();
		await expect( taxId ).toBeHidden();
		await shopper.locator( '#perfcf_customer_type' ).selectOption( 'Business' );
		await expect( taxId ).toBeVisible();
		expect( shopper.url() ).toBe( url );

		await shopper.locator( '#place_order' ).click();
		await expect( shopper.locator( '.woocommerce-error, .woocommerce-NoticeGroup-checkout' ) ).toContainText( 'Tax ID is a required field.' );

		await shopper.locator( '#perfcf_customer_type' ).selectOption( 'Private' );
		await expect( taxId ).toBeHidden();
		await shopper.locator( '#place_order' ).click();
		await expect( shopper ).toHaveURL( /order-received\/(\d+)/, { timeout: 30_000 } );

		// The block checkout, as a new guest: the rule is enforced there too (block-conditions.spec.ts), so Tax ID is hidden.
		await guest.close();
		const blockGuest = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const blockShopper = await blockGuest.newPage();
		await blockShopper.goto( `/?add-to-cart=${ productId }` );
		await blockShopper.goto( `/?page_id=${ blockId }` );
		await expect( blockShopper.getByLabel( 'Customer type' ) ).toBeVisible();
		await expect( blockShopper.getByLabel( 'Tax ID' ) ).toHaveCount( 0 );
		await blockShopper.getByLabel( 'Email address' ).fill( 'shopper@example.com' );
		await blockShopper.getByLabel( 'First name' ).fill( 'Sam' );
		await blockShopper.getByLabel( 'Last name' ).fill( 'Shopper' );
		await blockShopper.getByLabel( 'Address', { exact: true } ).fill( '1 High Street' );
		await blockShopper.getByLabel( 'City' ).fill( 'London' );
		await blockShopper.getByLabel( 'Postcode' ).fill( 'SW1A 1AA' );
		await blockShopper.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( blockShopper ).toHaveURL( /order-received\/(\d+)/, { timeout: 30_000 } );
		await blockGuest.close();
	} );
} );
