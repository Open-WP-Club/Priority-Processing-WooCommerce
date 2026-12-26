// @ts-check
const { test, expect } = require( '../fixtures' );

test.describe( 'Upgrade after purchase (My Account)', () => {
	test( 'a customer adds priority to a processing order and pays the fee', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_upgrade_enabled: '1' } );
		const order = await wpp.createOrder( { customer_id: wpp.seed.customer_id } );

		await wpp.loginAsCustomer( page );
		await page.goto( order.view_url );

		const offer = page.locator( '#wpp-upgrade' );
		await expect( offer ).toContainText( 'Need it faster?' );
		await expect( offer ).toContainText( '$7.50' );
		await offer.getByRole( 'button', { name: 'Add priority processing' } ).click();

		// The fee is paid as a separate order on the standard "pay for order" page.
		await page.waitForURL( /order-pay/ );
		await expect( page.locator( '.shop_table' ) ).toContainText( 'E2E Priority Fee' );
		await page.locator( '#payment_method_cod' ).check( { force: true } );
		await page.locator( '#place_order' ).click();
		await page.waitForURL( /order-received/ );

		const upgraded = await wpp.getOrder( order.id );
		expect( upgraded.priority ).toBe( 'yes' );
		expect( upgraded.fee_amount ).toBe( 7.5 );
		expect( upgraded.total ).toBe( 20 );
		expect( upgraded.upgrade_order ).toBeGreaterThan( 0 );

		const upgradeOrder = await wpp.getOrder( upgraded.upgrade_order );
		expect( upgradeOrder.status ).toBe( 'completed' );
		expect( upgradeOrder.created_via ).toBe( 'wpp_priority_upgrade' );
		expect( upgradeOrder.total ).toBe( 7.5 );

		// The offer is gone and the order view shows it as a priority order.
		await page.goto( order.view_url );
		await expect( page.locator( '#wpp-upgrade' ) ).toHaveCount( 0 );
	} );

	test( 'the orders list links to the offer', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_upgrade_enabled: '1' } );
		const order = await wpp.createOrder( { customer_id: wpp.seed.customer_id } );
		await wpp.createOrder( { customer_id: wpp.seed.customer_id, status: 'completed' } );

		await wpp.loginAsCustomer( page );
		await page.goto( `${ wpp.seed.my_account }orders/` );
		const links = page.getByRole( 'link', { name: 'Add priority' } );
		await expect( links ).toHaveCount( 1 );
		await links.click();
		await expect( page ).toHaveURL( new RegExp( `view-order/${ order.id }` ) );
		await expect( page.locator( '#wpp-upgrade' ) ).toBeVisible();
	} );

	test( 'no offer when the setting is off or the order is completed', async ( { page, wpp } ) => {
		const processing = await wpp.createOrder( { customer_id: wpp.seed.customer_id } );
		const completed = await wpp.createOrder( { customer_id: wpp.seed.customer_id, status: 'completed' } );

		await wpp.loginAsCustomer( page );
		await page.goto( processing.view_url );
		await expect( page.locator( '.woocommerce-order-details' ) ).toBeVisible();
		await expect( page.locator( '#wpp-upgrade' ) ).toHaveCount( 0 );

		await wpp.setOptions( { wpp_upgrade_enabled: '1' } );
		await page.goto( completed.view_url );
		await expect( page.locator( '.woocommerce-order-details' ) ).toBeVisible();
		await expect( page.locator( '#wpp-upgrade' ) ).toHaveCount( 0 );
	} );
} );
