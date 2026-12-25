import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';

// The Core fields tab's main flow (SPEC §9, F2): hide Company, require Phone, see both on the classic checkout.
test( 'hide company and require phone on the classic checkout', async ( { page, requestUtils } ) => {
	await page.goto( `${ OUR_SCREEN }&tab=core` );
	await page.locator( '[data-perfcf-core="company"] select' ).selectOption( 'hidden' );
	await page.locator( '[data-perfcf-core="phone"] select' ).selectOption( 'required' );
	await page.getByRole( 'button', { name: 'Save core fields' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Core fields saved.' );

	const product = await requestUtils.rest( {
		method: 'POST',
		path: '/wc/v3/products',
		data: { name: `Core fields product ${ Date.now() }`, type: 'simple', regular_price: '5', virtual: false },
	} );
	const checkout = await requestUtils.createPage( {
		title: `Classic checkout ${ Date.now() }`,
		content: '[woocommerce_checkout]',
		status: 'publish',
	} );
	await page.goto( `/?add-to-cart=${ ( product as { id: number } ).id }` );
	await page.goto( ( checkout as { link: string } ).link );
	await expect( page.locator( '#billing_phone' ) ).toBeVisible();
	await expect( page.locator( '#billing_company' ) ).toHaveCount( 0 );
	await page.locator( '#billing_phone' ).fill( '' );
	await page.locator( '#place_order' ).click();
	await expect( page.getByRole( 'alert' ) ).toContainText( 'Billing Phone is a required field.' );

	// Put the settings back for the other specs.
	await page.goto( `${ OUR_SCREEN }&tab=core` );
	await page.locator( '[data-perfcf-core="company"] select' ).selectOption( 'default' );
	await page.locator( '[data-perfcf-core="phone"] select' ).selectOption( 'default' );
	await page.getByRole( 'button', { name: 'Save core fields' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Core fields saved.' );
} );
