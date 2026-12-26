import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3, #60): in German, the admin, our screen, the home page and the
// classic checkout log no "translation loading … triggered too early" notice for our domain, and
// nothing from our files: we translate nothing before `init`. WordPress loads a domain just in time
// only when a translation file exists, so the spec brings a test-only one
// (tests/e2e/fixtures/performant-checkout-fields-for-woocommerce-de_DE.l10n.php). We ship no
// translations, so our heading is not asserted translated. Untranslatable strings are PHPCS's job.
const DOMAIN = 'performant-checkout-fields-for-woocommerce';
const FIXTURE = `wp-content/plugins/${ DOMAIN }/tests/e2e/fixtures/${ DOMAIN }-de_DE.l10n.php`;
const TARGET = `wp-content/languages/plugins/${ DOMAIN }-de_DE.l10n.php`;

let productId = 0;
let pageId = 0;
let checkoutUrl = '';
let savedCheckoutPage = '';
let savedComingSoon = '';

function restoreOption( name: string, value: string ): void {
	if ( value && 'false' !== value ) {
		wpCli( `option update ${ name } '${ value }' --format=json` );
	} else {
		wpCli( `option delete ${ name }` );
	}
}

test.describe( 'Org pain suite: text domain', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		savedCheckoutPage = wpCli( 'option get woocommerce_checkout_page_id --format=json' ).trim();
		savedComingSoon = wpCli( 'option get woocommerce_coming_soon --format=json' ).trim();
		wpCli( 'option update woocommerce_coming_soon \'"no"\' --format=json' );

		const page = await requestUtils.createPage( { title: 'Textdomain checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		wpCli( `option update woocommerce_checkout_page_id ${ page.id }` );
		checkoutUrl = page.link;
		pageId = page.id;
		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Textdomain test product', type: 'simple', regular_price: '10', virtual: true },
		} );
		productId = product.id;

		wpCli( 'language core install de_DE --activate' );
		testsCli( `mkdir -p wp-content/languages/plugins && cp ${ FIXTURE } ${ TARGET }` );
		expect( wpCli( 'option get WPLANG' ).trim(), 'the site is in the German locale' ).toBe( 'de_DE' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'site switch-language en_US' );
		testsCli( `rm -f ${ TARGET }` );
		restoreOption( 'woocommerce_checkout_page_id', savedCheckoutPage );
		restoreOption( 'woocommerce_coming_soon', savedComingSoon );
		if ( productId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ productId }`, params: { force: true } } );
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page } ) => {
		clearDebugLog();

		await page.goto( '/wp-admin/index.php' );
		await page.goto( OUR_SCREEN! );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await visitor.newPage();
		await shopper.goto( '/' );
		await shopper.goto( `/?add-to-cart=${ productId }` );
		await shopper.goto( checkoutUrl );
		await visitor.close();

		const log = readDebugLog();
		const early = log.split( '\n' ).filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
		expect( early, 'translations of ours loaded before init' ).toEqual( [] );
		expect( ourLogLines( log ), 'debug.log lines from our files' ).toEqual( [] );
	} );
} );
