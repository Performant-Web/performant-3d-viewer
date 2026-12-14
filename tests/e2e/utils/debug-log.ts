import { execFileSync } from 'node:child_process';

// wp-content/debug.log of the site under test, read and cleared through wp-env's tests-cli
// container, or directly when the tests run inside the site's own container (bin/check sets
// PERF3D_WP_ROOT to the WordPress folder).
const PLUGIN_PATH = 'plugins/performant-3d-viewer/';

// WP-CLI with 512M instead of the CLI's 128M. WooCommerce's CLI commands alone peak at ~124M
// on the dev image, so a theme that adds a few MB (Astra) made every `wp` call a fatal error
// (#38). This is the test harness's own WP-CLI, not what a shopper's page load gets.
const WP_CLI_MEMORY = 'perf3d_wp_bin="$(command -v wp)"; wp() { php -d memory_limit=512M "$perf3d_wp_bin" "$@"; }; ';

export function testsCli( command: string ): string {
	// stderr is captured, not shown: on success it is wp-env's progress noise; on failure it is
	// the reason, so it goes into the error (#32).
	const options = { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] } as const;
	const script = WP_CLI_MEMORY + command;
	const root = process.env.PERF3D_WP_ROOT;
	try {
		if ( root ) {
			return execFileSync( 'sh', [ '-c', script ], { ...options, cwd: root } );
		}
		return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'sh', '-c', script ], options );
	} catch ( error ) {
		const { status, stdout, stderr } = error as { status?: number | null; stdout?: string; stderr?: string };
		throw new Error(
			`Tests-site command failed (exit ${ status ?? 'unknown' }): ${ command }\n` +
				`stderr:\n${ stderr?.trim() || '(empty)' }\nstdout:\n${ stdout?.trim() || '(empty)' }`,
			{ cause: error }
		);
	}
}

export function clearDebugLog(): void {
	testsCli( ': > wp-content/debug.log' );
}

/** Test-only switch: a deliberate PHP notice from our plugin's folder (tests/e2e/fixtures/deliberate-notice.php). */
export function deliberateNotice( on: boolean ): void {
	testsCli(
		on
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/deliberate-notice-loader.php wp-content/mu-plugins/perf3d-deliberate-notice.php'
			: 'rm -f wp-content/mu-plugins/perf3d-deliberate-notice.php'
	);
}

export function readDebugLog(): string {
	return testsCli( 'cat wp-content/debug.log 2>/dev/null || true' );
}

/**
 * Lines that are ours: anything mentioning our plugin's files, and any fatal error.
 * Core and other plugins may log deprecations on trunk or new PHP versions; those aren't ours to fix.
 */
export function ourLogLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( PLUGIN_PATH ) || /PHP Fatal error/.test( line ) );
}

/** Test-only events for the Events screen (tests/e2e/fixtures/events.php). */
export function e2eEvents( action: 'add' | 'remove' ): void {
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/events.php ${ action }` );
}

/** Test-only run-log rows for the Log screen (tests/e2e/fixtures/log.php). */
export function e2eLog( action: 'add' | 'empty' | 'drop' | 'remove' ): void {
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/log.php ${ action }` );
}
