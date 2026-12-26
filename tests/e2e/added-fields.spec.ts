import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

// The Added fields tab's main flow (SPEC §9, F1): empty, add, list, edit, delete, empty again.
// A deleted key can't be reused (SPEC §14), so each run starts by deleting the fields option.
test.beforeEach( () => {
	wpCli( 'option delete perfcf_fields' );
} );

test( 'add, edit and delete an added field', async ( { page } ) => {
	await page.goto( OUR_SCREEN! );
	await expect( page.getByText( 'No added fields yet' ) ).toBeVisible();

	await page.getByRole( 'link', { name: 'Add field' } ).click();
	await page.getByLabel( 'Label' ).fill( 'PO number' );
	await page.getByLabel( 'Key' ).fill( 'po_number' );
	await page.getByLabel( 'Where' ).selectOption( 'order' );
	await page.getByLabel( 'Required', { exact: true } ).check();
	await page.getByRole( 'button', { name: 'Save field' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field saved.' );
	const row = page.locator( 'tbody tr', { hasText: 'PO number' } );
	await expect( row ).toContainText( 'po_number' );
	await expect( row ).toContainText( 'Order information' );
	await expect( row ).toContainText( 'Yes' );

	await row.getByRole( 'link', { name: 'Edit' } ).click();
	await page.getByLabel( 'Placeholder' ).fill( 'PO-1234' );
	await page.getByRole( 'button', { name: 'Save field' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field saved.' );

	await page.locator( 'tbody tr', { hasText: 'PO number' } ).getByRole( 'button', { name: 'Delete' } ).click();
	await expect( page.locator( '[data-perfcf-notice]' ) ).toContainText( 'Field deleted.' );
	await expect( page.getByText( 'No added fields yet' ) ).toBeVisible();
} );
