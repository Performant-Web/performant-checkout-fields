import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';

// Copy diagnostics (CORE C8, SPEC §12 P5): the block on our screen and the Copied. confirmation.
test( 'the diagnostics block shows versions, fields and checkout type, and copies', async ( { page, context } ) => {
	await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
	await page.goto( OUR_SCREEN as string );
	const block = page.locator( '#perfcf-diagnostics' );
	await expect( block ).toHaveValue( /WordPress: \d/ );
	await expect( block ).toHaveValue( /checkout type: (block|shortcode|neither)/ );
	await expect( block ).toHaveValue( /WooCommerce: \d/ );
	await page.getByRole( 'button', { name: 'Copy diagnostics' } ).click();
	await expect( page.locator( '#perfcf-copied' ) ).toHaveText( 'Copied.' );
} );
