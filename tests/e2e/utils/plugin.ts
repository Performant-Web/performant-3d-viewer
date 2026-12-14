import { testsCli } from './debug-log';

const FIXTURES = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures';

export const wp = ( args: string ): string => testsCli( `wp ${ args }` ).trim();

/** Activates or deactivates this plugin on the tests site, network-wide on multisite (as frontend-zero.spec.ts). */
export function setPluginActive( on: boolean ): void {
	const net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
	wp( `plugin ${ on ? 'activate' : 'deactivate' } performant-3d-viewer ${ net }` );
}

/** Copies a test-only fixture into the tests site's mu-plugins, or removes it. */
export function muPlugin( fixture: string, on: boolean ): void {
	const target = `wp-content/mu-plugins/perf3d-${ fixture }`;
	testsCli( on ? `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/${ fixture } ${ target }` : `rm -f ${ target }` );
}
