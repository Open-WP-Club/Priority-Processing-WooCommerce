// @ts-check
const { test, expect } = require( '../fixtures' );

test.describe( 'My Account priority badge', () => {
	test( 'priority orders show the badge, regular orders do not', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_account_badge_enabled: '1' } );
		const priority = await wpp.createOrder( { customer_id: wpp.seed.customer_id, priority: true } );
		const regular = await wpp.createOrder( { customer_id: wpp.seed.customer_id } );

		await wpp.loginAsCustomer( page );
		await page.goto( priority.view_url );
		const badge = page.locator( '.wpp-account-badge' );
		await expect( badge ).toContainText( 'E2E Priority Badge' );
		await expect( badge ).toContainText( 'E2E badge message' );

		await page.goto( regular.view_url );
		await expect( page.locator( '.woocommerce-order-details' ) ).toBeVisible();
		await expect( badge ).toHaveCount( 0 );
	} );

	test( 'the badge is hidden when switched off', async ( { page, wpp } ) => {
		const priority = await wpp.createOrder( { customer_id: wpp.seed.customer_id, priority: true } );

		await wpp.loginAsCustomer( page );
		await page.goto( priority.view_url );
		await expect( page.locator( '.woocommerce-order-details' ) ).toBeVisible();
		await expect( page.locator( '.wpp-account-badge' ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'REST API (wpp/v1)', () => {
	test( 'statistics endpoints refuse anonymous requests', async ( { request } ) => {
		expect( ( await request.get( '/wp-json/wpp/v1/stats' ) ).status() ).toBe( 401 );
		expect( ( await request.post( '/wp-json/wpp/v1/stats/refresh' ) ).status() ).toBe( 401 );
	} );

	test( 'an admin gets fresh statistics', async ( { wpp, requestUtils } ) => {
		await wpp.createOrder( { priority: true } );
		await wpp.createOrder( { priority: true } );
		await wpp.createOrder();

		const refreshed = await requestUtils.rest( { method: 'POST', path: '/wpp/v1/stats/refresh' } );
		expect( refreshed.message ).toBe( 'Statistics refreshed successfully' );
		expect( refreshed.stats.total_priority_orders ).toBe( 2 );
		expect( refreshed.stats.today_priority_orders ).toBe( 2 );
		expect( refreshed.stats.total_orders ).toBe( 3 );
		expect( refreshed.formatted ).toBeTruthy();

		const cached = await requestUtils.rest( { path: '/wpp/v1/stats' } );
		expect( cached.stats.total_priority_orders ).toBe( 2 );
	} );
} );
