// @ts-check
const { test, expect } = require( '../fixtures' );

test.use( { storageState: process.env.STORAGE_STATE_PATH } );

test.describe( 'Admin', () => {
	test( 'order meta box adds and removes priority', async ( { page, wpp } ) => {
		const order = await wpp.createOrder();
		await page.goto( order.edit_url );

		const box = page.locator( '#wpp_order_priority' );
		await expect( box ).toContainText( 'Standard Processing' );

		await box.locator( '#wpp-add-priority' ).click();
		await expect( box ).toContainText( 'Priority Processing Active' );
		await expect( box ).toContainText( '$7.50' );

		let saved = await wpp.getOrder( order.id );
		expect( saved.priority ).toBe( 'yes' );
		expect( saved.total ).toBe( 27.5 );
		expect( saved.fees ).toEqual( [ { name: 'E2E Priority Fee', total: 7.5, marked: true } ] );

		await box.locator( '#wpp-remove-priority' ).click();
		await expect( box ).toContainText( 'Standard Processing' );

		saved = await wpp.getOrder( order.id );
		expect( saved.priority ).toBe( '' );
		expect( saved.fees ).toEqual( [] );
		expect( saved.total ).toBe( 20 );
	} );

	test( 'completed orders cannot be changed', async ( { page, wpp } ) => {
		const order = await wpp.createOrder( { status: 'completed' } );
		await page.goto( order.edit_url );

		const box = page.locator( '#wpp_order_priority' );
		await expect( box ).toContainText( 'Cannot modify completed/cancelled orders' );
		await expect( box.locator( '#wpp-add-priority' ) ).toHaveCount( 0 );
	} );

	test( 'orders list: priority marker, filter and bulk action', async ( { page, wpp } ) => {
		const priority = await wpp.createOrder( { priority: true } );
		const regular = await wpp.createOrder();

		await page.goto( '/wp-admin/admin.php?page=wc-orders' );
		const row = ( /** @type {number} */ id ) => page.locator( `#order-${ id }` );
		await expect( row( priority.id ).locator( '.wpp-priority-flash' ) ).toBeVisible();
		await expect( row( regular.id ).locator( '.wpp-priority-flash' ) ).toHaveCount( 0 );

		await page.goto( '/wp-admin/admin.php?page=wc-orders&wpp_priority_filter=priority' );
		await expect( row( priority.id ) ).toBeVisible();
		await expect( row( regular.id ) ).toHaveCount( 0 );

		await page.goto( '/wp-admin/admin.php?page=wc-orders&wpp_priority_filter=not_priority' );
		await expect( row( regular.id ) ).toBeVisible();
		await expect( row( priority.id ) ).toHaveCount( 0 );

		await page.goto( '/wp-admin/admin.php?page=wc-orders' );
		await row( regular.id ).locator( 'input[type="checkbox"]' ).check();
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'wpp_mark_priority' );
		await page.locator( '#doaction' ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( '1 order marked as priority.' );
		expect( ( await wpp.getOrder( regular.id ) ).priority ).toBe( 'yes' );
	} );

	test( 'settings tab saves the fee and shows statistics', async ( { page, wpp } ) => {
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=priority-processing' );
		await page.locator( '#wpp_fee_amount' ).fill( '9.25' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.locator( '#message, .updated' ).first() ).toContainText( /saved/i );
		await expect( page.locator( '#wpp_fee_amount' ) ).toHaveValue( '9.25' );

		await wpp.createOrder( { priority: true } );
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=priority-processing&section=statistics' );
		await page.locator( '#wpp-refresh-stats' ).click();
		await expect( page.locator( '#stat-total-orders' ) ).toHaveText( '1' );
		await expect( page.locator( '#stat-today' ) ).toHaveText( '1' );
		await expect( page.locator( '#stat-total-revenue' ) ).toContainText( '9.25' );
	} );
} );
