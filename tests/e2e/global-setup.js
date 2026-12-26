// @ts-check
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { request } = require( '@playwright/test' );
const { RequestUtils } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Log in once (stores the admin cookie state), then seed the store.
 *
 * @param {import('@playwright/test').FullConfig} config
 */
module.exports = async function globalSetup( config ) {
	const { baseURL } = config.projects[ 0 ].use;
	const storageStatePath = /** @type {string} */ ( process.env.STORAGE_STATE_PATH );

	const probe = await request.newContext( { baseURL } );
	const alive = await probe
		.get( '/wp-json/' )
		.then( ( r ) => r.ok() )
		.catch( () => false );
	await probe.dispose();
	if ( ! alive ) {
		throw new Error( `WordPress is not reachable at ${ baseURL }. Start it with: pnpm run env:start` );
	}

	const requestUtils = await RequestUtils.setup( { baseURL, storageStatePath } );
	await requestUtils.setupRest();

	const seed = await requestUtils.rest( { method: 'POST', path: '/wpp-e2e/v1/setup' } );
	fs.writeFileSync( path.join( path.dirname( storageStatePath ), 'wpp-seed.json' ), JSON.stringify( seed, null, 2 ) );

	await requestUtils.request.dispose();
};
