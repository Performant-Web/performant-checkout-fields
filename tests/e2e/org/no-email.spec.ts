import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §13 "Never send field values anywhere"): with the plugin active,
// the main flow and one classic checkout order make no wp_mail() call whose direct caller is one of our files.
// WooCommerce's order emails are called by WooCommerce's files, so they pass even though F8 adds our values to them.
// The test-only mu-plugin tests/e2e/fixtures/mail-logger.php records each wp_mail() caller and sends nothing.
const PLUGIN_PATH = 'plugins/performant-checkout-fields-for-woocommerce/';
const WOOCOMMERCE_PATH = 'plugins/woocommerce/';
const MU_PLUGIN = 'wp-content/mu-plugins/perfcf-mail.php';
const LOG = 'wp-content/perfcf-mail.jsonl';

const FIELDS = {
	fields: [ { key: 'po_number', type: 'text', label: 'PO number', location: 'order', required: false, placeholder: '', options: [] } ],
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

/** The mail-logger's records so far: the calling file of each wp_mail(), relative to wp-content. */
function mailCallers(): string[] {
	return testsCli( `cat ${ LOG } 2>/dev/null || true` )
		.split( '\n' )
		.filter( ( line ) => line.trim() )
		.map( ( line ) => ( JSON.parse( line ) as { caller: string } ).caller );
}

test.describe( 'Org pain suite: no email from our code', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		wpCli( 'option delete perfcf_fields' );
		setOption( 'perfcf_fields', JSON.stringify( FIELDS ) );
		setOption( 'woocommerce_cheque_settings', JSON.stringify( { enabled: 'yes', title: 'Check payments' } ) );
		setOption( 'woocommerce_coming_soon', '"no"' );

		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-checkout-fields-for-woocommerce/tests/e2e/fixtures/mail-logger.php ${ MU_PLUGIN } && rm -f ${ LOG }` );

		const page = await requestUtils.createPage( { title: 'No email checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		wpCli( `option update woocommerce_checkout_page_id ${ page.id }` );
		checkoutUrl = page.link;
		pageId = page.id;

		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'No email test product', type: 'simple', regular_price: '10', virtual: true },
		} );
		productId = product.id;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( `rm -f ${ MU_PLUGIN } ${ LOG }` );
		wpCli( 'option delete perfcf_fields' );
		for ( const name of OPTIONS ) {
			if ( saved[ name ] && 'false' !== saved[ name ] ) {
				setOption( name, saved[ name ] );
			} else {
				wpCli( `option delete ${ name }` );
			}
		}
		await setPluginStatus( requestUtils, 'active' );
		if ( productId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ productId }`, params: { force: true } } );
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
	} );

	test( 'the main flow and one classic order make no wp_mail() call from our files', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		// A guest shopper: a fresh context, not the administrator's session that the main flow used.
		const guest = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await guest.newPage();
		await shopper.goto( `/?add-to-cart=${ productId }` );
		await shopper.goto( checkoutUrl );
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
		await expect( shopper.locator( '#payment_method_cheque' ) ).toBeAttached();
		await shopper.fill( '#perfcf_po_number', 'PO-1234' );
		await shopper.locator( '#place_order' ).click();
		await expect( shopper ).toHaveURL( /order-received\/(\d+)/, { timeout: 30_000 } );
		await guest.close();

		const callers = mailCallers();
		expect( callers.some( ( file ) => file.startsWith( WOOCOMMERCE_PATH ) ), 'the logger saw WooCommerce mail (proves it runs)' ).toBe( true );
		const ours = callers.filter( ( file ) => file.startsWith( PLUGIN_PATH ) );
		expect( ours, 'wp_mail() calls from our files (SPEC §13)' ).toEqual( [] );
	} );
} );
