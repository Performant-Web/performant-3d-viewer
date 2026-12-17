import { randomBytes } from 'node:crypto';
import { request, type APIRequestContext, type APIResponse } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { muPlugin } from '../utils/plugin';

// Every way to change our data refuses anonymous users, the roles without edit_products and missing
// nonces, and changes nothing (QUALITY §3 security.spec, SPEC §10, #47). Tests only: no permission changes.
type Role = 'subscriber' | 'contributor' | 'author' | 'shop_manager';
type Setup = { product: number; model: number; stl: number; modelUrl: string; users: Record< Role, number > };
type Caller = { name: string; api: APIRequestContext; user: number; nonces: Record< string, string > };
type EntryPoint = { hook: string; kind: 'ajax' | 'admin-post'; action: string };

const SCRIPT = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/security-state.php';
const fixture = ( args: string, context = '' ) => {
	const out = testsCli( `wp ${ context } eval-file ${ SCRIPT } ${ args }` );
	const start = out.search( /[[{]/ );
	return start < 0 ? null : JSON.parse( out.slice( start ) );
};
const stateHash = (): string => fixture( 'state' ).hash;

const PASSWORD = randomBytes( 18 ).toString( 'base64url' );
// ProductPanel::CONVERT_ACTION: the "Convert again" action and its nonce action.
const CONVERT_ACTION = 'perf3d_convert_stl';
let setup: Setup;
let baseURL: string;
const callers: Partial< Record< 'anonymous' | Role, Caller > > = {};

// An explicit empty session: without it the context gets the config's storageState, the administrator's.
const newSession = () => request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );

async function logIn( role: Role ): Promise< Caller > {
	const api = await newSession();
	await api.get( '/wp-login.php' ); // Sets the test cookie the login form wants.
	const res = await api.post( '/wp-login.php', {
		form: { log: `perf3d_sec_${ role }`, pwd: PASSWORD, testcookie: '1', 'wp-submit': 'Log In' },
		maxRedirects: 0,
	} );
	expect( res.status(), `${ role } logs in` ).toBe( 302 );
	const cookie = decodeURIComponent( ( await api.storageState() ).cookies.find( ( c ) => c.name.startsWith( 'wordpress_logged_in_' ) )?.value ?? '' );
	// Valid nonces for the caller's own session, the ones core's and WooCommerce's pages would print for them.
	// One WP-CLI call per user: each call loads WooCommerce, so the spec makes as few as it can.
	const actions = [ 'wp_rest', 'media-form', `update-post_${ setup.product }`, 'woocommerce_save_data', CONVERT_ACTION ];
	const nonces = fixture( `nonce ${ setup.users[ role ] } '${ cookie }' '${ actions.join( ',' ) }'` );
	return { name: role, api, user: setup.users[ role ], nonces };
}

const nonceFor = ( caller: Caller, action: string ): string => caller.nonces[ action ];

/** What a refusal must never show: the model's URL or file name, or our meta key. */
async function leaks( res: APIResponse ): Promise< string[] > {
	const body = await res.text();
	return [ setup.modelUrl, 'perf3d-secret-model', '_perf3d_models' ].filter( ( secret ) => body.includes( secret ) );
}

// The state after the last refused call is the next one's before, which halves the WP-CLI calls.
let lastHash: string | null = null;

/** Calls fn, then reports anything it changed in our state or leaked. */
async function refused( label: string, fn: () => Promise< APIResponse > ): Promise< string[] > {
	const before = lastHash ?? stateHash();
	const res = await fn();
	const problems = ( await leaks( res ) ).map( ( secret ) => `${ label }: answer shows ${ secret }` );
	lastHash = stateHash();
	if ( lastHash !== before ) {
		problems.push( `${ label }: changed our data (HTTP ${ res.status() })` );
	}
	return problems;
}

/** REST routes under any performant-3d namespace, from the REST index. */
async function restRoutes( api: APIRequestContext ): Promise< Array< { route: string; methods: string[] } > > {
	const index = await ( await api.get( '/index.php?rest_route=/' ) ).json();
	return Object.entries( index.routes as Record< string, { namespace: string; methods: string[] } > )
		.filter( ( [ , route ] ) => route.namespace.startsWith( 'performant-3d' ) )
		.map( ( [ route, { methods } ] ) => ( { route, methods } ) );
}

/** Every entry point found at run time, called as anonymous and a subscriber with and without a nonce. */
async function probeEntryPoints( admin: APIRequestContext ): Promise< string[] > {
	const routes = await restRoutes( admin );
	const actions: EntryPoint[] = fixture( 'entry-points', '--context=admin' );
	console.log( `security.spec entry points: REST ${ JSON.stringify( routes ) }; actions ${ JSON.stringify( actions ) }` );

	const anonymous = callers.anonymous!;
	const subscriber = callers.subscriber!;
	const restNonce = nonceFor( subscriber, 'wp_rest' );
	const problems: string[] = [];
	for ( const { route, methods } of routes ) {
		const path = route.replace( /\(\?P<\w+>[^)]+\)/g, String( setup.product ) );
		for ( const method of methods ) {
			for ( const [ caller, headers ] of [ [ anonymous, {} ], [ subscriber, {} ], [ subscriber, { 'X-WP-Nonce': restNonce } ] ] as const ) {
				const label = `${ method } ${ route } as ${ caller.name }${ 'X-WP-Nonce' in headers ? ' with a nonce' : '' }`;
				problems.push( ...( await refused( label, () => caller.api.fetch( `/index.php?rest_route=${ path }`, { method, headers, maxRedirects: 0 } ) ) ) );
			}
		}
	}
	for ( const { kind, action, hook } of actions ) {
		const url = kind === 'ajax' ? '/wp-admin/admin-ajax.php' : '/wp-admin/admin-post.php';
		for ( const caller of [ anonymous, subscriber ] ) {
			problems.push( ...( await refused( `${ hook } as ${ caller.name }`, () => caller.api.post( url, { form: { action }, maxRedirects: 0 } ) ) ) );
		}
	}
	return problems;
}

/** The product form's save as the caller: core's nonce for their session, our fields, and WooCommerce's nonce if asked. */
function saveProduct( caller: Caller, { coreNonce = true, wooNonce = false } = {} ): Promise< APIResponse > {
	const form: Record< string, string | number > = {
		action: 'editpost',
		originalaction: 'editpost',
		post_ID: setup.product,
		post_type: 'product',
		post_title: 'perf3d e2e security',
		perf3d_models_present: '1',
		'perf3d_models[0][id]': setup.model,
		'perf3d_models[0][poster]': 0,
		'perf3d_models[0][after]': 1,
	};
	if ( coreNonce && caller.user ) {
		form._wpnonce = nonceFor( caller, `update-post_${ setup.product }` );
	}
	if ( wooNonce ) {
		form.woocommerce_meta_nonce = nonceFor( caller, 'woocommerce_save_data' );
	}
	return caller.api.post( '/wp-admin/post.php', { form, maxRedirects: 0 } );
}

/** "Convert again" as the caller: the attachment ID in the parameter ProductPanel reads, and the nonce if given. */
function convertStl( caller: Caller, nonce?: string ): Promise< APIResponse > {
	const form: Record< string, string | number > = { action: CONVERT_ACTION, attachment: setup.stl };
	if ( nonce !== undefined ) {
		form._ajax_nonce = nonce;
	}
	return caller.api.post( '/wp-admin/admin-ajax.php', { form, maxRedirects: 0 } );
}

// A minimal valid file of each format, built here so no fixture is checked in.
function glb(): Buffer {
	const json = Buffer.from( '{"asset":{"version":"2.0"}}'.padEnd( 28, ' ' ) );
	const chunk = Buffer.alloc( 8 );
	chunk.writeUInt32LE( json.length, 0 );
	chunk.write( 'JSON', 4, 'latin1' );
	const header = Buffer.alloc( 12 );
	header.write( 'glTF', 0, 'latin1' );
	header.writeUInt32LE( 2, 4 );
	header.writeUInt32LE( 12 + chunk.length + json.length, 8 );
	return Buffer.concat( [ header, chunk, json ] );
}
const FILES = {
	glb: { mimeType: 'model/gltf-binary', buffer: glb() },
	gltf: { mimeType: 'model/gltf+json', buffer: Buffer.from( '{"asset":{"version":"2.0"}}' ) },
	stl: { mimeType: 'model/stl', buffer: Buffer.from( 'solid t\nfacet normal 0 0 1\nouter loop\nvertex 0 0 0\nvertex 1 0 0\nvertex 0 1 0\nendloop\nendfacet\nendsolid t\n' ) },
};
type Ext = keyof typeof FILES;
const fileName = ( role: Role, ext: Ext, via: string ) => `perf3d-upload-${ role }-${ via }.${ ext }`;

/** Media → Add New and the media modal's upload. */
function asyncUpload( caller: Caller, ext: Ext ): Promise< APIResponse > {
	const name = fileName( caller.name as Role, ext, 'async' );
	return caller.api.post( '/wp-admin/async-upload.php', {
		multipart: { name, action: 'upload-attachment', _wpnonce: nonceFor( caller, 'media-form' ), 'async-upload': { name, ...FILES[ ext ] } },
	} );
}

/** The block editor's upload. */
function restUpload( caller: Caller, ext: Ext ): Promise< APIResponse > {
	return caller.api.post( '/index.php?rest_route=/wp/v2/media', {
		headers: {
			'X-WP-Nonce': nonceFor( caller, 'wp_rest' ),
			'Content-Type': FILES[ ext ].mimeType,
			'Content-Disposition': `attachment; filename=${ fileName( caller.name as Role, ext, 'rest' ) }`,
		},
		data: FILES[ ext ].buffer,
	} );
}

const FILE_TYPE_ERROR = /not allowed to upload this file type/i;

test.describe( 'Security: every way to change our data (QUALITY §3, SPEC §10)', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( async () => {
		baseURL = String( test.info().project.use.baseURL );
		setup = fixture( `setup '${ PASSWORD }'` );
		callers.anonymous = { name: 'anonymous', api: await newSession(), user: 0, nonces: {} };
		for ( const role of [ 'subscriber', 'contributor', 'author', 'shop_manager' ] as const ) {
			callers[ role ] = await logIn( role );
		}
	} );

	// Each test starts from a fresh state hash: the controls change the state on purpose.
	test.beforeEach( () => {
		lastHash = null;
		// Every state check is a WP-CLI call that loads WooCommerce: give the many-call tests room.
		test.setTimeout( 300_000 );
	} );

	test.afterAll( async () => {
		for ( const caller of Object.values( callers ) ) {
			await caller.api.dispose();
		}
		fixture( 'teardown' );
	} );

	test( 'REST routes and admin-ajax / admin-post actions refuse anonymous users, subscribers and missing nonces', async ( { request: admin } ) => {
		expect( await probeEntryPoints( admin ) ).toEqual( [] );
	} );

	test( 'the product save refuses anonymous users, roles without edit_products, and a missing WooCommerce nonce', async () => {
		const before = stateHash();
		const anonymous = await saveProduct( callers.anonymous! );
		expect( anonymous.status() ).toBe( 302 );
		expect( anonymous.headers().location ).toContain( 'wp-login.php' );

		const problems = await refused( 'anonymous', () => saveProduct( callers.anonymous! ) );
		for ( const role of [ 'subscriber', 'contributor', 'author' ] as const ) {
			for ( const coreNonce of [ true, false ] ) {
				problems.push( ...( await refused( `${ role }${ coreNonce ? '' : ' without a nonce' }`, () => saveProduct( callers[ role ]!, { coreNonce } ) ) ) );
			}
		}
		// Core saves the post; WooCommerce never runs woocommerce_process_product_meta, so ProductPanel::save() doesn't run.
		problems.push( ...( await refused( 'shop manager without woocommerce_meta_nonce', () => saveProduct( callers.shop_manager! ) ) ) );
		expect( problems ).toEqual( [] );
		expect( stateHash() ).toBe( before );
	} );

	test( 'control: a shop manager with a valid nonce saves a model on the product', async () => {
		const res = await saveProduct( callers.shop_manager!, { wooNonce: true } );
		expect( res.status() ).toBe( 302 );
		expect( res.headers().location ).toContain( `post=${ setup.product }` );
		expect( fixture( 'state' ).models[ setup.product ] ).toEqual( [ { id: setup.model, poster: 0, after: 1 } ] );
	} );

	test( 'the STL conversion refuses anonymous users, roles without edit_products and missing nonces, and changes nothing', async () => {
		const before = stateHash();
		const problems = await refused( 'anonymous', () => convertStl( callers.anonymous! ) );
		for ( const role of [ 'subscriber', 'contributor', 'author' ] as const ) {
			const caller = callers[ role ]!;
			problems.push( ...( await refused( `${ role } with a nonce`, () => convertStl( caller, nonceFor( caller, CONVERT_ACTION ) ) ) ) );
			problems.push( ...( await refused( `${ role } without a nonce`, () => convertStl( caller ) ) ) );
		}
		problems.push( ...( await refused( 'shop manager without a nonce', () => convertStl( callers.shop_manager! ) ) ) );
		expect( problems ).toEqual( [] );
		expect( stateHash() ).toBe( before );
	} );

	test( 'control: a shop manager with a valid nonce converts the STL, and the state hash changes', async () => {
		const before = stateHash();
		const manager = callers.shop_manager!;
		try {
			const res = await convertStl( manager, nonceFor( manager, CONVERT_ACTION ) );
			expect( res.status() ).toBe( 200 );
			expect( ( await res.json() ).success ).toBe( true );
			expect( stateHash() ).not.toBe( before );
		} finally {
			fixture( `stl-reset ${ setup.stl }` );
		}
		expect( stateHash() ).toBe( before );
	} );

	test( 'uploads: an author (no edit_products) gets core\'s file-type error for .glb, .gltf and .stl, and nothing changes', async () => {
		const author = callers.author!;
		const before = stateHash();
		for ( const ext of Object.keys( FILES ) as Ext[] ) {
			const viaAsync = await asyncUpload( author, ext );
			const answer = await viaAsync.json();
			expect( answer.success, `async-upload ${ ext }` ).toBe( false );
			expect( answer.data.message ).toMatch( FILE_TYPE_ERROR );
			expect( await leaks( viaAsync ) ).toEqual( [] );

			const viaRest = await restUpload( author, ext );
			expect( viaRest.status(), `REST ${ ext }` ).toBeGreaterThanOrEqual( 400 );
			expect( ( await viaRest.json() ).message ).toMatch( FILE_TYPE_ERROR );
			expect( await leaks( viaRest ) ).toEqual( [] );
		}
		expect( stateHash() ).toBe( before );
	} );

	test( 'control: a shop manager uploads .glb, .gltf and .stl', async () => {
		const manager = callers.shop_manager!;
		for ( const ext of Object.keys( FILES ) as Ext[] ) {
			const viaAsync = await ( await asyncUpload( manager, ext ) ).json();
			expect( viaAsync.success, `async-upload ${ ext }: ${ JSON.stringify( viaAsync ) }` ).toBe( true );
			const viaRest = await restUpload( manager, ext );
			expect( viaRest.status(), `REST ${ ext }: ${ await viaRest.text() }` ).toBe( 201 );
		}
	} );

	// P6, the check checked: an admin-ajax action in our namespace that anyone may call and that writes
	// _perf3d_models (tests/e2e/fixtures/self-check-ajax.php) is found and reported.
	test( 'self-check: an unprotected admin-ajax action that writes our meta is caught', async ( { request: admin } ) => {
		muPlugin( 'self-check-ajax.php', true );
		try {
			const problems = await probeEntryPoints( admin );
			expect( problems.filter( ( p ) => /perf3d_e2e as anonymous: changed our data/.test( p ) ) ).not.toEqual( [] );
		} finally {
			muPlugin( 'self-check-ajax.php', false );
		}
	} );
} );
