import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { testsCli, wpCli } from './utils/debug-log';

// F7 (SPEC §8, §6 item 5) with the test express method (tests/e2e/fixtures/test-express-gateway.php, §15 item 2):
// the owner's warning on the Added fields tab, and a classic express order without the required field.
const FIELD = { key: 'po_number', type: 'text', label: 'PO number', location: 'order', required: true, placeholder: '', options: [] };
const OPTIONS = [ 'woocommerce_checkout_page_id', 'woocommerce_coming_soon' ];
const FIXTURE = 'wp-content/mu-plugins/perfcf-test-express.php';
const BILLING = {
	billing_first_name: 'Test',
	billing_last_name: 'Shopper',
	billing_country: 'GB',
	billing_address_1: '1 High Street',
	billing_city: 'London',
	billing_postcode: 'SW1A 1AA',
	billing_phone: '07000000000',
	billing_email: 'express@example.com',
};

let productId = 0;
let pageId = 0;
let checkoutUrl = '';
const orders: number[] = [];
const saved: Record< string, string > = {};

function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

function setOption( name: string, json: string ): void {
	wpCli( `option update ${ name } ${ quote( json ) } --format=json` );
}

function setField( required: boolean ): void {
	setOption( 'perfcf_fields', JSON.stringify( { fields: [ { ...FIELD, required } ] } ) );
}

/** The highest order ID on the site, 0 when there is none. */
function lastOrderId(): number {
	return Number( wpCli( `eval 'echo (int) current( wc_get_orders( array( "limit" => 1, "orderby" => "ID", "order" => "DESC", "return" => "ids" ) ) );'` ).trim() ) || 0;
}

/**
 * A guest's express payment on the classic checkout: the form's own fields and nonce, the billing address, the
 * test express method, and the PO number key left out (`absent`) or posted empty (`empty`).
 */
async function expressCheckout( browser: Browser, po: 'absent' | 'empty' ): Promise< { context: BrowserContext; body: { result: string; redirect?: string; messages?: string } } > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await page.goto( `/?add-to-cart=${ productId }` );
	await page.goto( checkoutUrl );
	await expect( page.locator( 'input[name="woocommerce-process-checkout-nonce"]' ) ).toHaveCount( 1 );
	const posted = await page.evaluate( () => {
		const form = document.querySelector( 'form.checkout' ) as HTMLFormElement;
		const data: Record< string, string > = {};
		new FormData( form ).forEach( ( value, name ) => {
			data[ name ] = String( value );
		} );
		return data;
	} );
	const form: Record< string, string > = { ...posted, ...BILLING, payment_method: 'perfcf-test-express' };
	if ( 'absent' === po ) {
		delete form.perfcf_po_number;
	} else {
		form.perfcf_po_number = '';
	}
	const response = await page.request.post( '/?wc-ajax=checkout', { form } );
	expect( response.ok() ).toBe( true );
	return { context, body: await response.json() };
}

test.describe( 'Express checkout', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-checkout-fields-for-woocommerce/tests/e2e/fixtures/test-express-gateway.php ${ FIXTURE }` );
		wpCli( 'option delete perfcf_fields' );
		setField( true );
		setOption( 'woocommerce_coming_soon', '"no"' );
		const page = await requestUtils.createPage( { title: 'Express checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		wpCli( `option update woocommerce_checkout_page_id ${ page.id }` );
		checkoutUrl = page.link;
		pageId = page.id;
		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Express test product', type: 'simple', regular_price: '10', virtual: true },
		} );
		productId = product.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of orders ) {
			wpCli( `eval 'wc_get_order( ${ id } ) && wc_get_order( ${ id } )->delete( true );'` );
		}
		testsCli( `rm -f ${ FIXTURE }` );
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

		expect( testsCli( `test -e ${ FIXTURE } && echo present || echo gone` ).trim() ).toBe( 'gone' );
		expect( wpCli( 'option get perfcf_fields --format=json' ).trim() ).toBe( '' );
		for ( const id of orders ) {
			expect( wpCli( `eval 'echo wc_get_order( ${ id } ) ? "present" : "gone";'` ).trim() ).toBe( 'gone' );
		}
		expect( wpCli( `eval 'echo get_post( ${ productId } ) ? "present" : "gone";'` ).trim() ).toBe( 'gone' );
		expect( wpCli( `eval 'echo get_post( ${ pageId } ) ? "present" : "gone";'` ).trim() ).toBe( 'gone' );
	} );

	test( 'the Added fields tab warns the owner only while the field is required', async ( { page } ) => {
		const warning = page.locator( '[data-perfcf-express-warning]' );
		await page.goto( OUR_SCREEN! );
		await expect( warning ).toContainText( 'Express payment buttons (Apple Pay, Google Pay, PayPal) don\'t show added fields.' );
		await expect( warning ).toContainText( 'Required fields: PO number.' );
		await expect( warning ).toContainText( 'marked "Not collected"' );

		setField( false );
		try {
			await page.goto( OUR_SCREEN! );
			await expect( page.locator( 'tbody tr', { hasText: 'PO number' } ) ).toBeVisible();
			await expect( warning ).toHaveCount( 0 );
			await expect( page.getByText( 'Required fields: PO number.' ) ).toHaveCount( 0 );
		} finally {
			setField( true );
		}
	} );

	test( 'an express order without the field is placed and marked "Not collected"', async ( { browser, page: adminPage } ) => {
		const { context, body } = await expressCheckout( browser, 'absent' );
		await context.close();
		expect( body.result, body.messages ).toBe( 'success' );
		const orderId = Number( body.redirect?.match( /order-received[\/=](\d+)/ )?.[ 1 ] );
		expect( orderId ).toBeGreaterThan( 0 );
		orders.push( orderId );

		const meta = wpCli( `eval 'echo wp_json_encode( wc_get_order( ${ orderId } )->get_meta( "_perfcf_not_collected" ) );'` );
		expect( JSON.parse( meta ) ).toContain( 'po_number' );

		await adminPage.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }` );
		if ( ! ( await adminPage.locator( '#perfcf_order_values' ).count() ) ) {
			await adminPage.goto( `/wp-admin/post.php?post=${ orderId }&action=edit` );
		}
		const box = adminPage.locator( '#perfcf_order_values' );
		await expect( box ).toContainText( 'Checkout fields' );
		await expect( box ).toContainText( 'PO number' );
		await expect( box ).toContainText( 'Not collected' );
	} );

	test( 'the same post with the field present and empty is refused', async ( { browser } ) => {
		const before = lastOrderId();
		const { context, body } = await expressCheckout( browser, 'empty' );
		await context.close();
		expect( body.result ).toBe( 'failure' );
		expect( ( body.messages ?? '' ).replace( /<[^>]*>/g, '' ) ).toContain( 'PO number is a required field.' );
		const after = lastOrderId();
		if ( after > before ) {
			orders.push( after );
		}
		expect( after ).toBe( before );
	} );
} );
