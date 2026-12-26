import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';

// The reorder main flow (SPEC §9, F4): A, B, C in Order information become C, A, B on the classic checkout.
test( 'reorder added fields with the Move buttons', async ( { page, browser, requestUtils } ) => {
	const stamp = Date.now();
	for ( const name of [ 'A', 'B', 'C' ] ) {
		await page.goto( `${ OUR_SCREEN }&action=add` );
		await page.getByLabel( 'Label' ).fill( `Reorder ${ name } ${ stamp }` );
		await page.getByLabel( 'Key' ).fill( `reorder_${ name.toLowerCase() }_${ stamp }` );
		await page.getByLabel( 'Where' ).selectOption( 'order' );
		await page.getByRole( 'button', { name: 'Save field' } ).click();
		await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field saved.' );
	}

	await page.goto( `${ OUR_SCREEN }&tab=core` );
	const list = page.locator( '[data-perfcf-section="order"]' );
	const item = ( name: string ) => list.locator( 'li', { hasText: `Reorder ${ name } ${ stamp }` } );
	await item( 'C' ).getByRole( 'button', { name: 'Move up' } ).click();
	await item( 'C' ).getByRole( 'button', { name: 'Move up' } ).click();
	await page.getByRole( 'button', { name: 'Save order' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Order saved.' );

	const product = await requestUtils.rest( {
		method: 'POST',
		path: '/wc/v3/products',
		data: { name: `Reorder product ${ stamp }`, type: 'simple', regular_price: '5' },
	} );
	const checkout = await requestUtils.createPage( {
		title: `Classic checkout ${ stamp }`,
		content: '[woocommerce_checkout]',
		status: 'publish',
	} );
	// A guest shopper in a fresh context keeps this spec's cart out of the others.
	const shopper = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const shop = await shopper.newPage();
	await shop.goto( `/?add-to-cart=${ ( product as { id: number } ).id }` );
	await shop.goto( ( checkout as { link: string } ).link );
	await expect( shop.locator( '#billing_email' ) ).toBeVisible();
	const html = await shop.content();
	await shopper.close();
	const at = ( name: string ) => html.indexOf( `Reorder ${ name } ${ stamp }` );
	expect( at( 'C' ) ).toBeGreaterThan( -1 );
	expect( at( 'C' ) ).toBeLessThan( at( 'A' ) );
	expect( at( 'A' ) ).toBeLessThan( at( 'B' ) );

	// Leave the site as the other specs expect it: no added fields.
	await page.goto( OUR_SCREEN! );
	for ( const name of [ 'A', 'B', 'C' ] ) {
		await page.locator( 'tbody tr', { hasText: `Reorder ${ name } ${ stamp }` } ).getByRole( 'button', { name: 'Delete' } ).click();
		await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field deleted.' );
	}
} );
