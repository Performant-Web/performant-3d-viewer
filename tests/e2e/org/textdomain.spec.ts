import fs from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { ourLogLines, testsCli } from '../utils/debug-log';
import { muPlugin, wp } from '../utils/plugin';
import { installedThemes } from '../global-setup';

// Stores outside English are customers too (P1, P7; factory QUALITY §3, #48). With the site in German and
// a test-only German translation of one string installed, every screen and page our code prints on loads
// without an early text-domain notice, and the product page shows the translation. Our JS shows no English
// of its own: its words come from the PHP-localized object, where translators reach them.
const SLUG = 'performant-3d-viewer';
const FIXTURES = `wp-content/plugins/${ SLUG }/tests/e2e/fixtures`;
const LANGUAGES = 'wp-content/languages/plugins';
const PO = `${ LANGUAGES }/${ SLUG }-de_DE.po`;
const POT = `${ LANGUAGES }/perf3d-e2e.pot`;
const CORE_PO = 'wp-content/languages/de_DE.po';
const CORE_MO = 'wp-content/languages/de_DE.mo';
const LOG = 'wp-content/debug.log';
const TRANSLATED = 'In 3D ansehen';

const json = < T >( out: string ): T => JSON.parse( out.slice( out.indexOf( '{' ) ) ) as T;
const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

/**
 * The site in German, with a German .mo of ours: the plugin's strings (wp i18n make-pot), "View in 3D"
 * translated, compiled with wp i18n make-mo. WordPress takes a site language only once its core files are
 * installed, and the tests site can't download them, so an empty core de_DE.mo stands in when there is none.
 * Off: the language as it was, and only what this made is removed.
 */
let previousLanguage = '';
let stubCore = false;
function german( on: boolean ): void {
	if ( on ) {
		previousLanguage = wp( `eval "echo get_option( 'WPLANG', '' );"` );
		stubCore = testsCli( `test -e ${ CORE_MO } && echo installed || echo missing` ).trim() === 'missing';
		testsCli(
			`mkdir -p ${ LANGUAGES } && ` +
				( stubCore ? `printf 'msgid ""\\nmsgstr "Content-Type: text/plain; charset=UTF-8\\\\n"\\n' > ${ CORE_PO } && wp i18n make-mo ${ CORE_PO } --quiet && rm -f ${ CORE_PO } && ` : '' ) +
				`wp i18n make-pot wp-content/plugins/${ SLUG } ${ POT } --slug=${ SLUG } --domain=${ SLUG } --include=src,${ SLUG }.php --skip-js --skip-audit --quiet && ` +
				`sed '/^msgid "View in 3D"$/{n;s/^msgstr ""$/msgstr "${ TRANSLATED }"/;}' ${ POT } > ${ PO } && ` +
				`grep -q '^msgstr "${ TRANSLATED }"$' ${ PO } && ` +
				`wp i18n make-mo ${ PO } --quiet && rm -f ${ PO } ${ POT } && test -s ${ LANGUAGES }/${ SLUG }-de_DE.mo`
		);
		wp( 'option update WPLANG de_DE' );
		expect( wp( 'eval "echo get_locale();"' ), 'the site language' ).toBe( 'de_DE' );
		return;
	}
	// Back before the core file goes: WordPress refuses a language that isn't installed. English is no option.
	wp( [ '', 'en_US' ].includes( previousLanguage ) ? 'option delete WPLANG' : `option update WPLANG ${ previousLanguage }` );
	testsCli( `rm -f ${ LANGUAGES }/${ SLUG }-de_DE.* ${ POT }${ stubCore ? ` ${ CORE_MO }` : '' }` );
}

const logSize = () => Number( testsCli( `wc -c < ${ LOG } 2>/dev/null || echo 0` ).trim() ) || 0;

/**
 * Our lines in debug.log since `offset`: a notice from our files or a fatal error (as every spec), and
 * the early-loading notice for our text domain. WordPress logs that one against its own functions.php,
 * so only the domain's name in the message makes it ours.
 */
function ourLinesSince( offset: number ): string[] {
	const log = testsCli( `[ "$(wc -c < ${ LOG } 2>/dev/null || echo 0)" -ge ${ offset } ] && tail -c +${ offset + 1 } ${ LOG } || cat ${ LOG } 2>/dev/null || true` );
	const early = log.split( '\n' ).filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ SLUG }</code>` ) );
	return [ ...new Set( [ ...ourLogLines( log ), ...early ] ) ];
}

/**
 * English a shopper or store owner would read, in a script's string literals: two words or more, or one
 * capitalised word. Comments and the 'use strict' directive are skipped; selectors, class names, events and
 * MIME types don't match. Regular expression literals aren't parsed: ours hold no quotes.
 */
function englishLiterals( source: string ): string[] {
	const found: string[] = [];
	const prose = /[A-Za-z]{2,}[,.!?…]? [A-Za-z]{2,}|^[A-Z][a-z]{2,}/;
	for ( let i = 0; i < source.length; i++ ) {
		const two = source.slice( i, i + 2 );
		if ( two === '//' ) {
			i = source.indexOf( '\n', i ) + 1 || source.length;
		} else if ( two === '/*' ) {
			i = source.indexOf( '*/', i + 2 ) + 1 || source.length;
		} else if ( `'"\``.includes( source[ i ] ) ) {
			const quote = source[ i ];
			let end = i + 1;
			while ( end < source.length && source[ end ] !== quote ) {
				end += source[ end ] === '\\' ? 2 : 1;
			}
			const literal = source.slice( i + 1, end );
			if ( literal !== 'use strict' && prose.test( literal.replace( /\$\{[^}]*\}/g, ' ' ).trim() ) ) {
				found.push( literal );
			}
			i = end;
		}
	}
	return found;
}

test.describe( 'Translations load on time, in German (QUALITY §3)', () => {
	test.describe.configure( { mode: 'serial' } );

	let previousTheme = '';
	let offset = 0;
	let pages: { product: string; shortcode: string; edit: number };

	test.beforeAll( () => {
		test.setTimeout( 120_000 );
		previousTheme = wp( 'option get stylesheet' );
		// WooCommerce's own gallery, in a SPEC §9 theme that ships with WordPress.
		wp( 'theme activate twentytwentyfive' );
		const products = json< { model: string } >( testsCli( `wp eval-file ${ FIXTURES }/gallery.php setup` ) );
		const viewer = json< { box: string } >( testsCli( `wp eval-file ${ FIXTURES }/viewer.php setup` ) );
		pages = {
			product: products.model,
			shortcode: viewer.box,
			edit: Number( wp( `eval "echo url_to_postid( '${ products.model }' );"` ) ),
		};
		// The main site's option, on multisite too: get_locale() reads it before the network's.
		german( true );
	} );

	test.afterAll( () => {
		german( false );
		testsCli( `wp eval-file ${ FIXTURES }/gallery.php teardown` );
		testsCli( `wp eval-file ${ FIXTURES }/viewer.php teardown` );
		if ( previousTheme && previousTheme !== 'twentytwentyfive' && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	test.beforeEach( () => {
		offset = logSize();
	} );

	// Checked after every page, failed or not, so the notice is reported with the page that caused it.
	test.afterEach( ( {}, testInfo ) => {
		if ( ! testInfo.title.startsWith( 'self-check' ) ) {
			expect.soft( ourLinesSince( offset ), 'early text-domain or other notices of ours in debug.log' ).toEqual( [] );
		}
	} );

	test( 'the product edit screen with the "3D models" box', async ( { page, admin } ) => {
		await admin.visitAdminPage( 'post.php', `post=${ pages.edit }&action=edit` );
		await expect( page.locator( '#perf3d_models .perf3d-model' ) ).toHaveCount( 1 );
	} );

	test( 'the media library upload screen', async ( { page, admin } ) => {
		await admin.visitAdminPage( 'media-new.php' );
		await expect( page.locator( '#plupload-upload-ui, .media-upload-form' ).first() ).toBeVisible();
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test( 'a product page with a model slide shows "View in 3D" in German, before and after it is pressed', async ( { page } ) => {
			await page.goto( path( pages.product ) );
			// The model is the second slide: its thumbnail brings it into view.
			await page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' ).nth( 1 ).click();
			const button = page.locator( '.perf3d-slide' ).getByRole( 'button', { name: TRANSLATED } );
			await expect( button ).toBeVisible();
			await button.click();
			const viewer = page.locator( '.perf3d-slide model-viewer' );
			await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
		} );

		test( 'a page with the shortcode', async ( { page } ) => {
			await page.goto( path( pages.shortcode ) );
			await expect( page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: TRANSLATED } ) ).toBeVisible();
		} );
	} );

	// P6, the check checked: translating one of our strings at load, before `init`
	// (tests/e2e/fixtures/self-check-early-textdomain.php), is reported.
	test( 'self-check: our text domain loaded before init is caught', async ( { page } ) => {
		muPlugin( 'self-check-early-textdomain.php', true );
		try {
			await page.goto( path( pages.shortcode ) );
		} finally {
			muPlugin( 'self-check-early-textdomain.php', false );
		}
		expect( ourLinesSince( offset ).join( '\n' ) ).toMatch( /_load_textdomain_just_in_time.*performant-3d-viewer/ );
	} );
} );

test.describe( 'Every string our scripts show is translatable', () => {
	test( 'assets/js has no English of its own: its words come from the PHP-localized object', () => {
		const scripts = fs.readdirSync( 'assets/js' ).filter( ( file ) => file.endsWith( '.js' ) );
		expect( scripts.length ).toBeGreaterThan( 0 );
		const found = scripts.flatMap( ( file ) => englishLiterals( fs.readFileSync( `assets/js/${ file }`, 'utf8' ) ).map( ( text ) => `${ file }: "${ text }"` ) );
		expect( found ).toEqual( [] );
	} );

	// P6: the scan finds English in a literal, and passes over comments and code-like strings.
	test( 'self-check: the scan finds English and passes over the rest', () => {
		const sample = `// A comment, "not a string".\nconst a = 'Loading the model…'; const b = "Retry";\nconst c = '.perf3d-model__id'; const d = \`perf3d_models[\${ i }][id]\`; /* Some 'quoted text' */ const e = 'model/gltf-binary';`;
		expect( englishLiterals( sample ) ).toEqual( [ 'Loading the model…', 'Retry' ] );
	} );
} );
