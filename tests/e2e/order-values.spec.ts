import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import { wpCli } from './utils/debug-log';

// F8's main flow: a guest places a classic-checkout order with "PO number"; the thank-you page shows it and the
// admin sees it in the order's "Checkout fields" box.
const FIELDS = {
	fields: [ { key: 'po_number', type: 'text', label: 'PO number', location: 'order', required: false, placeholder: '', options: [] } ],
};
const OPTIONS = [ 'woocommerce_checkout_page_id', 'woocommerce_cheque_settings', 'woocommerce_coming_soon' ];

let productId = 0;
let pageId = 0;
let checkoutUrl = '';
const saved: Record< string, string > = {};

function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

async function placeOrder( browser: Browser ): Promise< { page: Page; context: BrowserContext } > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await page.goto( `/?add-to-cart=${ productId }` );
	await page.goto( checkoutUrl );
	await page.evaluate( () => {
		const jq = ( window as unknown as { jQuery: ( s: string ) => { val: ( v: string ) => { trigger: ( e: string ) => void } } } ).jQuery;
		jq( '#billing_country' ).val( 'GB' ).trigger( 'change' );
	} );
	await page.locator( '#billing_first_name' ).fill( 'Test' );
	await page.locator( '#billing_last_name' ).fill( 'Shopper' );
	await page.locator( '#billing_address_1' ).fill( '1 High Street' );
	await page.locator( '#billing_city' ).fill( 'London' );
	await page.locator( '#billing_postcode' ).fill( 'SW1A 1AA' );
	await page.locator( '#billing_phone' ).fill( '07000000000' );
	await page.locator( '#billing_email' ).fill( 'shopper@example.com' );
	await page.locator( '#perfcf_po_number' ).fill( 'PO-8841' );
	await page.locator( '#payment_method_cheque' ).check();
	await page.locator( '#place_order' ).click();

	return { page, context };
}

test.describe( 'Order values', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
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

	test( 'the thank-you page and the order screen show the value', async ( { browser, page: adminPage } ) => {
		const { page, context } = await placeOrder( browser );
		await page.waitForURL( /order-received/ );
		await expect( page.locator( '.perfcf-order-values' ) ).toContainText( 'PO number: PO-8841' );
		const orderId = page.url().match( /order-received\/(\d+)/ )?.[ 1 ] ?? new URL( page.url() ).searchParams.get( 'order-received' );
		await context.close();

		await adminPage.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }` );
		if ( ! ( await adminPage.locator( '#perfcf_order_values' ).count() ) ) {
			await adminPage.goto( `/wp-admin/post.php?post=${ orderId }&action=edit` );
		}
		await expect( adminPage.locator( '#perfcf_order_values' ) ).toContainText( 'Checkout fields' );
		await expect( adminPage.locator( '#perfcf_order_values' ) ).toContainText( 'PO-8841' );
	} );

	test( 'a block theme\'s Order Confirmation page shows the value once', async ( { browser } ) => {
		const previous = wpCli( 'option get stylesheet' ).trim();
		wpCli( 'theme activate twentytwentyfive' );
		try {
			const { page, context } = await placeOrder( browser );
			await page.waitForURL( /order-received/ );
			await expect( page.locator( '.perfcf-order-values' ) ).toHaveCount( 1 );
			await expect( page.locator( '.perfcf-order-values' ) ).toContainText( 'PO number: PO-8841' );
			await expect( page.getByText( 'PO-8841' ) ).toHaveCount( 1 );
			await context.close();
		} finally {
			wpCli( `theme activate ${ previous }` );
		}
	} );
} );
