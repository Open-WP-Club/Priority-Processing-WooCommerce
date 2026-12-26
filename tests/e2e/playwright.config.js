// @ts-check
/**
 * End-to-end tests against the local wp-env site.
 *
 *   pnpm run env:start          # WordPress + WooCommerce on http://localhost:8888
 *   pnpm run test:e2e:install   # once: download the Chromium build Playwright uses
 *   pnpm run test:e2e
 */
const path = require( 'node:path' );
const { defineConfig, devices } = require( '@playwright/test' );

process.env.WP_BASE_URL ??= 'http://localhost:8888';
process.env.WP_ARTIFACTS_PATH ??= path.join( __dirname, '../../artifacts' );
process.env.STORAGE_STATE_PATH ??= path.join( process.env.WP_ARTIFACTS_PATH, 'storage-states/admin.json' );

module.exports = defineConfig( {
	testDir: './specs',
	outputDir: path.join( process.env.WP_ARTIFACTS_PATH, 'test-results' ),
	globalSetup: require.resolve( './global-setup.js' ),
	// Every spec changes shared plugin options and orders, so run them one at a time.
	workers: 1,
	fullyParallel: false,
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 1 : 0,
	timeout: 60_000,
	expect: { timeout: 15_000 },
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : [ [ 'list' ] ],
	use: {
		baseURL: process.env.WP_BASE_URL,
		locale: 'en-US',
		timezoneId: 'UTC',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'retain-on-failure',
	},
	projects: [ { name: 'chromium', use: { ...devices[ 'Desktop Chrome' ] } } ],
} );
