import { gzipSync } from 'zlib';
import { request as playwrightRequest, type APIRequestContext, type TestInfo } from '@playwright/test';
import { test, expect, type RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, testsCli, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// Checkout page budgets (SPEC §10 rows "Classic checkout page load" and "Block checkout page load", §6 item 2):
// with three added fields stored (one per location) and a product in a guest's cart, the classic and the block
// checkout pages are each requested in alternating rounds, plugin inactive then active, measured server-side by the
// test-only harness (tests/e2e/fixtures/perf-mu-plugin.php). The median query counts may differ by none at all, and
// neither page's HTML may load a script or stylesheet of ours. Times are attached, not asserted (DECISIONS row 109).
const RUNS = 50;
const ROUNDS = 5;
const CART_LINES = 10;
const OUR_PATH = '/performant-checkout-fields-for-woocommerce/';
const FIELDS = {
	fields: [
		{ key: 'budget_po', type: 'text', label: 'Budget PO', location: 'order', required: false, placeholder: '', options: [] },
		{ key: 'budget_dock', type: 'select', label: 'Budget dock', location: 'address', required: false, placeholder: '', options: [ 'North', 'South' ] },
		{ key: 'budget_news', type: 'checkbox', label: 'Budget news', location: 'contact', required: false, placeholder: '', options: [] },
		{ key: 'budget_tax', type: 'text', label: 'Budget tax', location: 'order', required: false, placeholder: '', options: [], condition: { field: 'budget_news', test: 'checked', value: '' } },
	],
};
// Prints 1 when Blocks\Register::enforced() is true for the stored budget_cart field (F15, SPEC §10 v0.3).
const ENFORCED_BUDGET_CART = `eval '$f = \\Performant\\CheckoutFields\\Fields\\Store::fields(); foreach ( $f as $x ) { if ( "budget_cart" === $x["key"] ) { echo (int) \\Performant\\CheckoutFields\\Blocks\\Register::enforced( $x, $f ); } }'`;
// Guests see a "coming soon" page instead of the shop while this is "yes".
const OPTIONS = [ 'woocommerce_coming_soon' ];

type Samples = Record< string, { queries: number; total_ms: number }[] >;

function median( values: number[] ): number {
	const sorted = [ ...values ].sort( ( a, b ) => a - b );
	const middle = Math.floor( sorted.length / 2 );
	return sorted.length % 2 ? sorted[ middle ] : ( sorted[ middle - 1 ] + sorted[ middle ] ) / 2;
}

function pathOf( link: string ): string {
	const url = new URL( link );
	return url.pathname + url.search;
}

/** One shell word, single-quoted. */
function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

/** As in frontend-zero.spec.ts: toggling a plugin makes WooCommerce's parts query again once; none is ours. */
function settle(): void {
	testsCli( 'wp transient delete jetpack_connection_active_plugins_refresh >/dev/null 2>&1 || true' );
	testsCli( 'wp option update action_scheduler_migration_status complete >/dev/null 2>&1 || true' );
	testsCli( 'wp transient set wc_installing no >/dev/null 2>&1 || true' );
}

/** Request each path `runs` times (after one unmeasured warm-up load) and add the samples to `into`. */
async function sample( shopper: APIRequestContext, paths: string[], runs: number, into: Samples ): Promise< void > {
	for ( const path of paths ) {
		await shopper.get( path, { maxRedirects: 0 } );
	}
	perfSamples();
	for ( const path of paths ) {
		for ( let i = 0; i < runs; i++ ) {
			await shopper.get( path, { maxRedirects: 0, headers: { 'X-Perfcf-Perf': '1' } } );
		}
	}
	for ( const [ path, rows ] of Object.entries( perfSamples() ) ) {
		( into[ path ] ??= [] ).push( ...rows );
	}
}

async function compare( requestUtils: RequestUtils, shopper: APIRequestContext, paths: string[] ) {
	const off: Samples = {};
	const on: Samples = {};
	for ( let round = 0; round < ROUNDS; round++ ) {
		await setPluginStatus( requestUtils, 'inactive' );
		settle();
		await sample( shopper, paths, RUNS / ROUNDS, off );
		await setPluginStatus( requestUtils, 'active' );
		settle();
		await sample( shopper, paths, RUNS / ROUNDS, on );
	}
	return { off, on };
}

/** Medians per page, inactive then active; attaches the report and fails on any added query. */
async function expectNoAddedQueries( testInfo: TestInfo, pages: { name: string; path: string }[], off: Samples, on: Samples ): Promise< void > {
	const figures = pages.map( ( { name, path } ) => {
		const rowsOff = off[ path ] ?? [];
		const rowsOn = on[ path ] ?? [];
		expect( rowsOff.length, `samples for ${ name }, inactive` ).toBeGreaterThanOrEqual( RUNS - ROUNDS );
		expect( rowsOn.length, `samples for ${ name }, active` ).toBeGreaterThanOrEqual( RUNS - ROUNDS );
		const queries = [ median( rowsOff.map( ( row ) => row.queries ) ), median( rowsOn.map( ( row ) => row.queries ) ) ];
		const ms = [ median( rowsOff.map( ( row ) => row.total_ms ) ), median( rowsOn.map( ( row ) => row.total_ms ) ) ];
		return {
			name,
			added: queries[ 1 ] - queries[ 0 ],
			line: `${ name } (${ path }): queries ${ queries[ 0 ] } → ${ queries[ 1 ] }; median ${ ms[ 0 ].toFixed( 2 ) } → ${ ms[ 1 ].toFixed( 2 ) } ms (not gated)`,
		};
	} );
	const report = [ 'inactive → active, per checkout page:', ...figures.map( ( figure ) => `  ${ figure.line }` ) ].join( '\n' );
	console.log( report );
	await testInfo.attach( 'checkout-budget.txt', { body: report, contentType: 'text/plain' } );
	const failures = figures.filter( ( { added } ) => added !== 0 ).map( ( { name, added } ) => `${ name }: ${ added } added queries (median)` );
	expect( failures, `+0 queries on the checkout pages (SPEC §10)\n${ report }\n` ).toEqual( [] );
}

/** The URLs of the scripts and stylesheets a page's HTML loads. */
function assetUrls( html: string ): string[] {
	const scripts = [ ...html.matchAll( /<script\b[^>]*\bsrc=["']([^"']+)["']/gi ) ].map( ( match ) => match[ 1 ] );
	const styles = [ ...html.matchAll( /<link\b[^>]*>/gi ) ]
		.map( ( match ) => match[ 0 ] )
		.filter( ( tag ) => /\brel=["']?stylesheet/i.test( tag ) )
		.map( ( tag ) => /\bhref=["']([^"']+)["']/i.exec( tag )?.[ 1 ] ?? '' );
	return [ ...scripts, ...styles ];
}

test.describe( 'Checkout page budgets', () => {
	test.describe.configure( { timeout: 600_000 } );

	const saved: Record< string, string > = {};
	let productId = 0;
	let classicId = 0;
	let blockId = 0;
	let pages: { name: string; path: string; marker: RegExp }[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name } --format=json` ).trim();
		}
		wpCli( 'option update woocommerce_coming_soon no' );
		wpCli( 'option delete perfcf_fields' );
		wpCli( `option update perfcf_fields ${ quote( JSON.stringify( FIELDS ) ) } --format=json` );

		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Checkout budget product', type: 'simple', regular_price: '10', virtual: true },
		} );
		productId = product.id;
		const classic = await requestUtils.createPage( { title: 'Budget classic checkout', content: '[woocommerce_checkout]', status: 'publish' } );
		const block = await requestUtils.createPage( {
			title: 'Budget block checkout',
			content: '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout is-loading"></div><!-- /wp:woocommerce/checkout -->',
			status: 'publish',
		} );
		classicId = classic.id;
		blockId = block.id;
		pages = [
			{ name: 'classic', path: pathOf( classic.link ), marker: /<form[^>]*\bwoocommerce-checkout\b/ },
			{ name: 'block', path: pathOf( block.link ), marker: /wp-block-woocommerce-checkout/ },
		];
		perfHarness( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		perfHarness( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option delete perfcf_fields' );
		for ( const name of OPTIONS ) {
			if ( saved[ name ] && 'false' !== saved[ name ] ) {
				wpCli( `option update ${ name } ${ quote( saved[ name ] ) } --format=json` );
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

	test( 'classic and block checkout: +0 queries and none of our assets', async ( { requestUtils, baseURL }, testInfo ) => {
		// A guest with the product in the cart: an empty cart sends the classic checkout to the cart page.
		const shopper = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		expect( ( await shopper.get( `/?add-to-cart=${ productId }` ) ).ok(), 'the product is added to the cart' ).toBe( true );

		await setPluginStatus( requestUtils, 'active' );
		const assets: string[] = [];
		for ( const { name, path, marker } of pages ) {
			const response = await shopper.get( path, { maxRedirects: 0 } );
			const html = await response.text();
			expect( response.status(), `the ${ name } checkout loads, not a redirect` ).toBe( 200 );
			expect( html, `the ${ name } page is a checkout` ).toMatch( marker );
			if ( 'classic' === name ) {
				// Our fields are registered on the page being measured.
				expect( html ).toContain( 'perfcf_budget_po' );
			}
			assets.push( ...assetUrls( html ).filter( ( url ) => url.includes( OUR_PATH ) ).map( ( url ) => `${ name }: ${ url }` ) );
		}
		// A condition is stored: the classic checkout loads exactly conditions.js (≤ 2 KB gzip) and no stylesheet of ours;
		// the block checkout loads none of ours (SPEC §10 v0.2, §6 item 2).
		expect( assets.filter( ( asset ) => asset.startsWith( 'block' ) ), 'none of ours on the block checkout' ).toEqual( [] );
		expect( assets, 'one script of ours on the classic checkout' ).toHaveLength( 1 );
		expect( assets[ 0 ] ).toMatch( /^classic: .*assets\/js\/conditions\.js/ );
		const script = await shopper.get( assets[ 0 ].replace( /^classic: /, '' ) );
		expect( gzipSync( await script.body() ).length, 'conditions.js gzip size' ).toBeLessThanOrEqual( 2048 );

		const paths = pages.map( ( page ) => page.path );
		const { off, on } = await compare( requestUtils, shopper, paths );
		await shopper.dispose();

		await expectNoAddedQueries( testInfo, pages, off, on );
	} );

	test( 'block checkout with enforced rules and a 10-line cart: +0 queries and none of our assets (v0.3)', async ( { requestUtils, baseURL }, testInfo ) => {
		// SPEC §10 v0.3 row. budget_tax's condition reads a contact value (pinned: value_contact); budget_cart's cart rule
		// reads the cart's simple-product ids (pinned: product_ids). Both are enforced on the block checkout (F15).
		const cartIds: number[] = [];
		try {
			for ( let line = 0; line < CART_LINES; line++ ) {
				const product = await requestUtils.rest< { id: number } >( {
					method: 'POST',
					path: '/wc/v3/products',
					data: { name: `Checkout budget cart ${ line + 1 }`, type: 'simple', regular_price: '10', virtual: true },
				} );
				cartIds.push( product.id );
			}
			const withRule = {
				fields: [
					...FIELDS.fields,
					{ key: 'budget_cart', type: 'text', label: 'Budget cart', location: 'order', required: true, placeholder: '', options: [], cart: { products: [ cartIds[ 0 ] ], categories: [] } },
				],
			};
			wpCli( `option update perfcf_fields ${ quote( JSON.stringify( withRule ) ) } --format=json` );
			// Without this, a fallback to v0.2's shown-and-optional registration would pass the budget asserts below.
			const enforced = wpCli( ENFORCED_BUDGET_CART ).trim();
			expect( enforced, 'budget_cart is enforced on the block checkout (F15)' ).toBe( '1' );

			const shopper = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			for ( const id of cartIds ) {
				expect( ( await shopper.get( `/?add-to-cart=${ id }` ) ).ok(), `product ${ id } is added to the cart` ).toBe( true );
			}
			const cart = await shopper.get( '/?rest_route=/wc/store/v1/cart' );
			const { items } = ( await cart.json() ) as { items: unknown[] };
			expect( items.length, 'the guest cart has 10 lines' ).toBe( CART_LINES );

			const block = pages.find( ( page ) => 'block' === page.name );
			if ( ! block ) {
				throw new Error( 'the block checkout page was not created in beforeAll' );
			}
			await setPluginStatus( requestUtils, 'active' );
			const response = await shopper.get( block.path, { maxRedirects: 0 } );
			const html = await response.text();
			expect( response.status(), 'the block checkout loads, not a redirect' ).toBe( 200 );
			expect( html, 'the block page is a checkout' ).toMatch( block.marker );
			const ours = assetUrls( html ).filter( ( url ) => url.includes( OUR_PATH ) );
			expect( ours, 'none of ours on the block checkout with enforced rules' ).toEqual( [] );

			const { off, on } = await compare( requestUtils, shopper, [ block.path ] );
			await shopper.dispose();
			await expectNoAddedQueries( testInfo, [ block ], off, on );
		} finally {
			wpCli( `option update perfcf_fields ${ quote( JSON.stringify( FIELDS ) ) } --format=json` );
			for ( const id of cartIds ) {
				await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ id }`, params: { force: true } } );
			}
		}
	} );
} );
