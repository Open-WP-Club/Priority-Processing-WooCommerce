// @ts-check
const { test, expect } = require( '../fixtures' );

test.use( { storageState: process.env.STORAGE_STATE_PATH } );

const ORDERS_LIST = '/wp-admin/admin.php?page=wc-orders';

test.describe( 'Order handling (admin)', () => {
	test( 'overdue priority orders are flagged, announced and filterable', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_sla_hours: '24' } );
		const late = await wpp.createOrder( { priority: true, hours_ago: 30 } );
		const fresh = await wpp.createOrder( { priority: true } );

		await page.goto( ORDERS_LIST );
		const notice = page.locator( '.wpp-overdue-notice' );
		await expect( notice ).toContainText( '1 priority order has been waiting longer than 24 hours.' );
		await expect( page.locator( `#order-${ late.id } .column-wpp_priority` ) ).toContainText( 'Overdue: waiting' );
		await expect( page.locator( `#order-${ fresh.id } .column-wpp_priority` ) ).toContainText( 'Waiting' );
		await expect( page.locator( `#order-${ fresh.id } .column-wpp_priority` ) ).not.toContainText( 'Overdue' );

		await notice.getByRole( 'link', { name: 'Show them' } ).click();
		await expect( page.locator( '#wpp-priority-filter' ) ).toHaveValue( 'overdue' );
		await expect( page.locator( `#order-${ late.id }` ) ).toBeVisible();
		await expect( page.locator( `#order-${ fresh.id }` ) ).toHaveCount( 0 );
	} );

	test( 'open priority orders can be listed first', async ( { page, wpp } ) => {
		const priority = await wpp.createOrder( { priority: true, hours_ago: 5 } );
		const regular = await wpp.createOrder();
		const rows = page.locator( '#the-list tr' );

		await page.goto( ORDERS_LIST );
		await expect( rows.first() ).toHaveId( `order-${ regular.id }` );

		await wpp.setOptions( { wpp_sort_priority_first: '1' } );
		await page.goto( ORDERS_LIST );
		await expect( rows.first() ).toHaveId( `order-${ priority.id }` );

		// Sorting by a column overrides it.
		await page.goto( `${ ORDERS_LIST }&orderby=date&order=desc` );
		await expect( rows.first() ).toHaveId( `order-${ regular.id }` );
	} );

	test( 'removing priority from a paid order refunds the fee', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_refund_on_remove: '1' } );
		const order = await wpp.createOrder( { priority: true, paid: true } );

		await page.goto( order.edit_url );
		const box = page.locator( '#wpp_order_priority' );
		await expect( box ).toContainText( 'The priority fee will be refunded to the customer.' );
		await expect( box ).toContainText( 'Dispatch by:' );

		await box.locator( '#wpp-remove-priority' ).click();
		await expect( box ).toContainText( 'Standard Processing' );

		const saved = await wpp.getOrder( order.id );
		expect( saved.priority ).toBe( '' );
		expect( saved.refunded ).toBe( 7.5 );
		expect( saved.total ).toBe( 27.5 );
		expect( saved.fees ).toHaveLength( 1 );
	} );

	test( 'the new settings sections save', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=priority-processing&section=pricing' );
		await page.locator( '#wpp_fee_type' ).selectOption( 'percent' );
		await page.locator( '#wpp_fee_percent' ).fill( '12.5' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.locator( '#wpp_fee_type' ) ).toHaveValue( 'percent' );
		await expect( page.locator( '#wpp_fee_percent' ) ).toHaveValue( '12.5' );

		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=priority-processing&section=orders' );
		await page.locator( '#wpp_sla_hours' ).fill( '6' );
		await page.locator( '#wpp_upgrade_enabled' ).check();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.locator( '#wpp_sla_hours' ) ).toHaveValue( '6' );
		await expect( page.locator( '#wpp_upgrade_enabled' ) ).toBeChecked();

		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=priority-processing&section=schedule' );
		await page.locator( '#wpp_holidays' ).fill( '12-25\nnonsense' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.locator( '#wpp_holidays' ) ).toHaveValue( '12-25' );
	} );

	test( 'statistics show the performance figures', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=priority-processing&section=statistics' );
		for ( const label of [ 'Fee Revenue This Month', 'Priority Rate (30 days)', 'Avg. Time to Complete: Priority (30 days)', 'Overdue Priority Orders' ] ) {
			await expect( page.locator( '.wpp-stat-card', { hasText: label } ) ).toBeVisible();
		}
	} );

	test( 'coupons and products get their priority checkboxes', async ( { page, wpp } ) => {
		await page.goto( `/wp-admin/post.php?post=${ wpp.seed.excluded_product_id }&action=edit` );
		await expect( page.locator( '#_wpp_exclude_priority' ) ).toBeChecked();

		await page.goto( '/wp-admin/post-new.php?post_type=shop_coupon' );
		await expect( page.getByText( 'Free priority processing', { exact: true } ) ).toBeVisible();
	} );
} );
