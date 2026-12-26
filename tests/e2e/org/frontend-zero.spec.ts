import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';

// SPEC §8, pages without a model: +0 queries and 0 bytes of our JS or CSS (SPEC §5.1, QUALITY §3, #36).
// A must-use harness (tests/e2e/fixtures/perf-harness.php) logs each front-end request's query count
// and times; the spec compares the median counts with our plugin active and inactive.
type Name = 'home' | 'shop' | 'product' | 'post' | 'page';
type Sample = { url: string; tag: string; queries: number; query_ms: number; peak_bytes: number; request_ms: number };

const OURS = '/performant-3d-viewer/';
// Our folder in a URL, JSON-escaped (\/performant-3d-viewer\/) or not.
const OURS_IN_HTML = /[^"'\s]*\\?\/performant-3d-viewer\\?\/[^"'\s]*/g;
const RUNS = 5;
const PLUGIN = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures';
const MU_PLUGIN = 'wp-content/mu-plugins/perf3d-perf-harness.php';
const RESULTS = 'wp-content/uploads/perf3d-e2e';

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( action: 'setup' | 'teardown' ) => testsCli( `wp eval-file ${ PLUGIN }/frontend-zero.php ${ action }` );
const harness = ( on: boolean ) =>
	testsCli(
		on
			? `mkdir -p wp-content/mu-plugins && cp ${ PLUGIN }/perf-harness-loader.php ${ MU_PLUGIN } && rm -rf ${ RESULTS }`
			: `rm -f ${ MU_PLUGIN } && rm -rf ${ RESULTS }`
	);
const samples = (): Sample[] =>
	testsCli( `cat ${ RESULTS }/requests.jsonl 2>/dev/null || true` )
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '{' ) )
		.map( ( line ) => JSON.parse( line ) as Sample );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};
const median = ( values: number[] ) => {
	const sorted = [ ...values ].sort( ( a, b ) => a - b );
	return sorted[ Math.floor( sorted.length / 2 ) ];
};

let urls: Record< Name, string >;

test.describe( 'Front end without a model (SPEC §8)', () => {
	// As a shopper sees it: logged out.
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( () => {
		harness( true );
		const out = fixture( 'setup' );
		urls = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	// The harness leaves the tests site whether the spec passed or failed.
	test.afterAll( () => {
		harness( false );
		fixture( 'teardown' );
	} );

	test( '+0 queries: the median query count is the same with the plugin active and inactive', async ( { playwright, baseURL }, testInfo ) => {
		// One request per call, logged out, with a fresh cookie jar each time so every run is the same.
		const load = async ( url: string, tag: string ) => {
			const context = await playwright.request.newContext( { baseURL, extraHTTPHeaders: { 'X-Perf3d-Tag': tag } } );
			try {
				const response = await context.get( path( url ) );
				expect( response.ok(), `${ url } answered ${ response.status() }` ).toBe( true );
			} finally {
				await context.dispose();
			}
		};
		const measure = async ( state: 'active' | 'inactive' ) => {
			for ( const [ name, url ] of Object.entries( urls ) ) {
				await load( url, 'warm-up' );
				for ( let run = 0; run < RUNS; run++ ) {
					await load( url, `${ state }:${ name }:${ run }` );
				}
			}
		};

		// Any change to the active plugins makes WooCommerce's bundled libraries do extra work on the
		// next requests (Action Scheduler re-checks its migration, Jetpack's connection package refreshes
		// a flag), whichever plugin changed. So both states are measured right after one toggle, and
		// Jetpack's flag, which activating sets and deactivating clears, is cleared both times.
		const net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
		// WP-Cron is held the same way (#72): the harness stops tagged requests spawning it, and the
		// events that are due run here, before each state, so neither state measures a site mid-cron.
		// Not silent (#140): a failing run throws with WP-CLI's output in the message, and every run's
		// output (the event count) is attached below.
		const cron: string[] = [];
		const toggle = ( action: 'activate' | 'deactivate' ) => {
			wp( `plugin ${ action } performant-3d-viewer ${ net }` );
			testsCli( 'wp transient delete jetpack_connection_active_plugins_refresh >/dev/null 2>&1 || true' );
			cron.push( wp( 'cron event run --due-now' ) );
		};
		try {
			toggle( 'deactivate' );
			toggle( 'activate' );
			await measure( 'active' );
			toggle( 'deactivate' );
			await measure( 'inactive' );
		} finally {
			wp( `plugin activate performant-3d-viewer ${ net }` );
			await testInfo.attach( 'wp-cron.txt', { body: cron.join( '\n---\n' ), contentType: 'text/plain' } );
		}

		const all = samples();
		// The raw log, so a failure can be read from the report alone (#72).
		await testInfo.attach( 'requests.jsonl', { body: all.map( ( s ) => JSON.stringify( s ) ).join( '\n' ), contentType: 'application/x-ndjson' } );
		const of = ( state: string, name: string ) => {
			// The last line for a tag is the page itself, after any redirect.
			const byTag = new Map( all.filter( ( s ) => s.tag.startsWith( `${ state }:${ name }:` ) ).map( ( s ) => [ s.tag, s ] ) );
			const runs = [ ...byTag.values() ];
			expect( runs, `the harness logged ${ RUNS } ${ state } requests for ${ urls[ name as Name ] }` ).toHaveLength( RUNS );
			return {
				queries: median( runs.map( ( s ) => s.queries ) ),
				queryMs: median( runs.map( ( s ) => s.query_ms ) ),
				requestMs: median( runs.map( ( s ) => s.request_ms ) ),
				peakKb: Math.round( median( runs.map( ( s ) => s.peak_bytes ) ) / 1024 ),
				samples: runs.map( ( s ) => s.queries ),
			};
		};

		const table = [ '| Page | Queries active / inactive | Query time ms active / inactive | Request time ms active / inactive | Peak memory KB active / inactive |', '| --- | --- | --- | --- | --- |' ];
		const results = ( Object.keys( urls ) as Name[] ).map( ( name ) => ( { name, on: of( 'active', name ), off: of( 'inactive', name ) } ) );
		for ( const { name, on, off } of results ) {
			table.push( `| ${ name } | ${ on.queries } / ${ off.queries } | ${ on.queryMs } / ${ off.queryMs } | ${ on.requestMs } / ${ off.requestMs } | ${ on.peakKb } / ${ off.peakKb } |` );
		}
		// Times are reported, not enforced: SPEC §8 sets no time budget for pages without a model.
		console.log( `Medians of ${ RUNS } runs each:\n${ table.join( '\n' ) }` );
		await testInfo.attach( 'frontend-zero.md', { body: table.join( '\n' ), contentType: 'text/markdown' } );

		// Every page's medians and samples in each failure message, so it says what moved and where (#72).
		const detail = results
			.map( ( { name, on, off } ) => `${ name }: active ${ on.queries } [${ on.samples.join( ', ' ) }], inactive ${ off.queries } [${ off.samples.join( ', ' ) }]` )
			.join( '; ' );
		// The detail goes on the first failing page only, so a red run shows it once, not once per page.
		let shown = false;
		for ( const { name, on, off } of results ) {
			const failing = on.queries !== off.queries;
			const message = `SPEC §8, +0 queries on ${ urls[ name ] }: ${ on.queries } active, ${ off.queries } inactive.` + ( failing && ! shown ? ` Query counts, median [samples]: ${ detail }` : '' );
			shown = shown || failing;
			expect.soft( on.queries, message ).toBe( off.queries );
		}
	} );

	for ( const name of [ 'home', 'shop', 'product', 'post', 'page' ] as Name[] ) {
		test( `0 bytes of ours on the ${ name } page`, async ( { page } ) => {
			const requests: string[] = [];
			page.on( 'request', ( request ) => requests.push( request.url() ) );

			const response = await page.goto( path( urls[ name ] ) );
			const html = await response!.text();
			await page.waitForLoadState( 'networkidle' );

			const inHtml = html.match( OURS_IN_HTML ) ?? [];
			expect.soft( inHtml, `SPEC §8, 0 bytes: our URLs in the HTML of ${ urls[ name ] }` ).toEqual( [] );
			expect.soft( requests.filter( ( url ) => new URL( url ).pathname.includes( OURS ) ), `SPEC §8, 0 bytes: requests for our files on ${ urls[ name ] }` ).toEqual( [] );
		} );
	}
} );
