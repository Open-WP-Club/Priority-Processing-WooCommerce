// @ts-check
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const base = require( '@playwright/test' );
const { RequestUtils } = require( '@wordpress/e2e-test-utils-playwright' );

/** Plugin options every test starts from; specs override what they exercise. */
const DEFAULT_OPTIONS = {
	wpp_enabled: '1',
	wpp_fee_amount: '7.50',
	wpp_fee_label: 'E2E Priority Fee',
	wpp_section_title: 'Express Options',
	wpp_checkbox_label: 'Priority processing + Express shipping',
	wpp_description: 'Processed first and shipped express.',
	wpp_allow_guests: '1',
	wpp_allowed_user_roles: [ 'customer' ],
	wpp_min_order_amount: '0',
	wpp_daily_limit: '0',
	wpp_cutoff_time: '',
	wpp_cart_button_enabled: '0',
	wpp_cart_message_enabled: '0',
	wpp_cart_message_mode: 'always',
	wpp_cart_messages: 'E2E cart message',
	wpp_cart_message_threshold: '0',
	wpp_product_message_enabled: '0',
	wpp_product_message_mode: 'always',
	wpp_product_messages: 'E2E product message',
	wpp_account_badge_enabled: '0',
	wpp_account_badge_label: 'E2E Priority Badge',
	wpp_account_badge_message: 'E2E badge message',
	wpp_fee_type: 'fixed',
	wpp_fee_percent: '0',
	wpp_fee_min: '0',
	wpp_fee_max: '0',
	wpp_free_threshold: '0',
	wpp_free_roles: [],
	wpp_excluded_categories: [],
	wpp_working_days: [ '1', '2', '3', '4', '5', '6', '7' ],
	wpp_holidays: '',
	wpp_dispatch_date_enabled: '0',
	wpp_sla_hours: '0',
	wpp_sort_priority_first: '0',
	wpp_refund_on_remove: '0',
	wpp_upgrade_enabled: '0',
	wpp_e2e_locale: '',
};

/**
 * @typedef {{ id: number, status: string, total: number, priority: string, edit_url: string,
 *             fees: { name: string, total: number, marked: boolean }[], refunded: number, fee_amount: number,
 *             dispatch_by: string, upgrade_order: number, created_via: string, view_url: string }} E2EOrder
 */

const test = base.test.extend( {
	/** Authenticated REST client for the admin user (one per worker). */
	requestUtils: [
		async ( {}, use, workerInfo ) => {
			const requestUtils = await RequestUtils.setup( {
				baseURL: workerInfo.project.use.baseURL,
				storageStatePath: process.env.STORAGE_STATE_PATH,
			} );
			await requestUtils.setupRest();
			await use( requestUtils );
			await requestUtils.request.dispose();
		},
		{ scope: 'worker' },
	],

	/** Seed data + helpers; resets options and orders before every test. */
	wpp: async ( { requestUtils }, use ) => {
		const seed = JSON.parse(
			fs.readFileSync( path.join( path.dirname( /** @type {string} */ ( process.env.STORAGE_STATE_PATH ) ), 'wpp-seed.json' ), 'utf8' )
		);
		const rest = ( /** @type {any} */ args ) => requestUtils.rest( args );

		const helpers = {
			seed,
			/** @param {Record<string, unknown>} options */
			setOptions: ( options ) => rest( { method: 'POST', path: '/wpp-e2e/v1/options', data: options } ),
			deleteOrders: () => rest( { method: 'DELETE', path: '/wpp-e2e/v1/orders' } ),
			/** @returns {Promise<E2EOrder>} */
			createOrder: ( { priority = false, status = 'processing', customer_id = 0, hours_ago = 0, paid = false } = {} ) =>
				rest( { method: 'POST', path: '/wpp-e2e/v1/orders', data: { priority, status, customer_id, hours_ago, paid } } ),
			/** @returns {Promise<E2EOrder>} */
			getOrder: ( /** @type {number} */ id ) => rest( { path: `/wpp-e2e/v1/orders/${ id }` } ),
			/** @returns {Promise<E2EOrder|null>} */
			latestOrder: () => rest( { path: '/wpp-e2e/v1/orders/latest' } ),
			/** Put the e2e product in the cart of the page's (guest) session. */
			addToCart: async ( /** @type {import('@playwright/test').Page} */ page, productId = seed.product_id ) => {
				const response = await page.goto( `/?add-to-cart=${ productId }` );
				base.expect( response?.ok() ).toBeTruthy();
			},
			/** Log the page in as the e2e customer. */
			loginAsCustomer: async ( /** @type {import('@playwright/test').Page} */ page ) => {
				await page.goto( '/wp-login.php' );
				await page.locator( '#user_login' ).fill( seed.customer_login );
				await page.locator( '#user_pass' ).fill( seed.customer_pass );
				await page.locator( '#wp-submit' ).click();
				await page.waitForURL( ( url ) => ! url.pathname.includes( 'wp-login.php' ) );
			},
		};

		await helpers.deleteOrders();
		await helpers.setOptions( DEFAULT_OPTIONS );
		await use( helpers );
	},
} );

/** Fill the classic (shortcode) checkout billing form. */
async function fillClassicBilling( /** @type {import('@playwright/test').Page} */ page ) {
	await page.locator( '#billing_first_name' ).fill( 'E2E' );
	await page.locator( '#billing_last_name' ).fill( 'Customer' );
	await page.locator( '#billing_address_1' ).fill( '1 Test Street' );
	await page.locator( '#billing_city' ).fill( 'Los Angeles' );
	await page.locator( '#billing_postcode' ).fill( '90001' );
	await page.locator( '#billing_phone' ).fill( '5555555555' );
	await page.locator( '#billing_email' ).fill( 'e2e@example.com' );
}

module.exports = { test, expect: base.expect, DEFAULT_OPTIONS, fillClassicBilling };
