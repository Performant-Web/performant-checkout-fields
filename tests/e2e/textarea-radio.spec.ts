import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

// F14's main flow: add a textarea and a required radio through the Added fields form, then place an order with
// both on the classic checkout (a radio and a textarea) and on the block checkout (a select and a text input).
const OPTIONS = [ 'woocommerce_checkout_page_id', 'woocommerce_cheque_settings', 'woocommerce_coming_soon', 'woocommerce_default_country' ];

let productId = 0;
let classicPageId = 0;
let classicUrl = '';
let blockCheckoutId = '';
let recreatedCheckoutPage = false;
const saved: Record< string, string > = {};

function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

async function addField( page: Page, type: string, label: string, key: string, options = '', required = false ): Promise< void > {
	await page.goto( OUR_SCREEN! );
	await page.getByRole( 'link', { name: 'Add field' } ).click();
	await page.getByLabel( 'Type' ).selectOption( type );
	await page.getByLabel( 'Label' ).fill( label );
	await page.getByLabel( 'Key' ).fill( key );
	await page.getByLabel( 'Where' ).selectOption( 'order' );
	if ( required ) {
		await page.getByLabel( 'Required', { exact: true } ).check();
	}
	if ( options ) {
		await page.getByLabel( 'Options' ).fill( options );
	}
	await page.getByRole( 'button', { name: 'Save field' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field saved.' );
}

test.describe( 'Textarea and radio', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		wpCli( 'option delete perfcf_fields' );
		setOption( 'woocommerce_cheque_settings', JSON.stringify( { enabled: 'yes', title: 'Check payments' } ) );
		setOption( 'woocommerce_coming_soon', '"no"' );
		setOption( 'woocommerce_default_country', '"GB"' );
		// The org specs delete every page, WooCommerce's own checkout page with them: make it again for the block half.
		blockCheckoutId = saved.woocommerce_checkout_page_id.replace( /"/g, '' );
		if ( 'gone' === wpCli( `eval 'echo get_post( ${ Number( blockCheckoutId ) } ) ? "present" : "gone";'` ).trim() ) {
			wpCli( `eval 'WC_Install::create_pages();'` );
			blockCheckoutId = wpCli( 'option get woocommerce_checkout_page_id' ).trim();
			recreatedCheckoutPage = true;
		}
		const page = await requestUtils.createPage( { title: 'Classic checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		classicPageId = page.id;
		classicUrl = page.link;
		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Textarea radio test product', type: 'simple', regular_price: '10', virtual: true },
		} );
		productId = product.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'option delete perfcf_fields' );
		if ( recreatedCheckoutPage ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ blockCheckoutId }`, params: { force: true } } );
		}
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
		if ( classicPageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ classicPageId }`, params: { force: true } } );
		}
	} );

	test( 'added through the form, both types work on both checkouts', async ( { page: admin, browser } ) => {
		await admin.goto( OUR_SCREEN! );
		await admin.getByRole( 'link', { name: 'Add field' } ).click();
		await expect( admin.getByText( 'On the block checkout a radio is shown as a select' ) ).toBeVisible();
		await addField( admin, 'textarea', 'Delivery note', 'delivery_note' );
		await addField( admin, 'radio', 'Contact by', 'contact_by', 'Email\nPhone', true );
		await expect( admin.locator( 'tbody tr', { hasText: 'Contact by' } ) ).toContainText( 'Radio' );
		await expect( admin.locator( 'tbody tr', { hasText: 'Delivery note' } ) ).toContainText( 'Textarea' );

		// Classic checkout.
		wpCli( `option update woocommerce_checkout_page_id ${ classicPageId }` );
		let context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		let page = await context.newPage();
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( classicUrl );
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
		await page.locator( '#payment_method_cheque' ).check();
		await expect( page.locator( 'input[type=radio][name="perfcf_contact_by"]' ) ).toHaveCount( 2 );
		await expect( page.locator( 'textarea[name="perfcf_delivery_note"]' ) ).toHaveCount( 1 );

		await page.locator( '#place_order' ).click();
		await expect( page.locator( '.woocommerce-error, .woocommerce-NoticeGroup-checkout' ) ).toContainText( 'Contact by is a required field.' );

		await page.locator( 'input[type=radio][name="perfcf_contact_by"][value="Phone"]' ).check();
		await page.locator( 'textarea[name="perfcf_delivery_note"]' ).fill( 'Line one\nLine two' );
		await page.locator( '#place_order' ).click();
		await page.waitForURL( /order-received/, { timeout: 30_000 } );
		const classicId = new URL( page.url() ).pathname.match( /order-received\/(\d+)/ )?.[ 1 ] ?? new URL( page.url() ).searchParams.get( 'order-received' );
		await context.close();

		await admin.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ classicId }` );
		if ( ! ( await admin.locator( '#perfcf_order_values' ).count() ) ) {
			await admin.goto( `/wp-admin/post.php?post=${ classicId }&action=edit` );
		}
		const box = admin.locator( '#perfcf_order_values' );
		await expect( box ).toContainText( 'Phone' );
		await expect( box.locator( 'br' ) ).toHaveCount( 1 );
		await expect( box ).toContainText( 'Line one' );
		await expect( box ).toContainText( 'Line two' );

		// Block checkout: WooCommerce's own checkout page.
		wpCli( `option update woocommerce_checkout_page_id ${ blockCheckoutId }` );
		context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		page = await context.newPage();
		await page.goto( `/?add-to-cart=${ productId }` );
		await page.goto( `/?page_id=${ blockCheckoutId }` );
		await expect( page.getByLabel( 'Delivery note' ) ).toBeVisible();
		await expect( page.locator( 'select' ).filter( { hasText: 'Email' } ) ).toHaveCount( 1 );
		await expect( page.locator( 'input[type=radio]' ) ).toHaveCount( 0 );
		await page.getByLabel( 'Email address' ).fill( 'shopper@example.com' );
		await page.getByLabel( 'First name' ).fill( 'Sam' );
		await page.getByLabel( 'Last name' ).fill( 'Shopper' );
		await page.getByLabel( 'Address', { exact: true } ).fill( '1 High Street' );
		await page.getByLabel( 'City' ).fill( 'London' );
		await page.getByLabel( 'Postcode' ).fill( 'SW1A 1AA' );
		await page.locator( 'select' ).filter( { hasText: 'Email' } ).selectOption( 'Email' );
		await page.getByLabel( 'Delivery note' ).fill( 'Leave at the door' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await page.waitForURL( /order-received\/(\d+)/, { timeout: 30_000 } );
		await context.close();
	} );
} );
