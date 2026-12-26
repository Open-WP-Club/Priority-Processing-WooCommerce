// @ts-check
const { test, expect, fillClassicBilling } = require( '../fixtures' );

/** Place the classic checkout order with cash on delivery. */
async function placeClassicOrder( /** @type {import('@playwright/test').Page} */ page ) {
	await page.waitForLoadState( 'networkidle' );
	await page.locator( '#payment_method_cod' ).check( { force: true } );
	await page.locator( '#place_order' ).click();
	await page.waitForURL( /order-received/ );
}

test.describe( 'Fee rules', () => {
	test( 'a percentage fee follows the cart subtotal', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_fee_type: 'percent', wpp_fee_percent: '10' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		const section = page.locator( '#wpp-priority-section' );
		await expect( section ).toContainText( '(+ $2.00)' );

		await fillClassicBilling( page );
		await page.locator( '#priority_processing' ).check();
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toContainText( '$2.00' );
		await placeClassicOrder( page );

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( 'yes' );
		expect( order?.fee_amount ).toBe( 2 );
		expect( order?.fees ).toEqual( [ { name: 'E2E Priority Fee', total: 2, marked: true } ] );
	} );

	test( 'priority is free above the subtotal threshold, still flagged on the order', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_free_threshold: '15' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#wpp-priority-section' ) ).toContainText( '(Free)' );
		await fillClassicBilling( page );
		await page.locator( '#priority_processing' ).check();
		await placeClassicOrder( page );
		await expect( page.getByText( 'Priority Processing Activated!' ) ).toBeVisible();

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( 'yes' );
		expect( order?.fees ).toEqual( [] );
		expect( order?.total ).toBe( 20 );
	} );

	test( 'the Checkout Block shows the free label and the "free over" hint', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_free_threshold: '100' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );

		const section = page.locator( '.wpp-priority-section' );
		await expect( section ).toContainText( 'Free for orders over $100.00' );
		await expect( section ).toContainText( '$7.50' );

		await wpp.setOptions( { wpp_free_threshold: '15' } );
		await page.reload();
		await expect( section ).toContainText( '(Free)' );
		await expect( section ).not.toContainText( 'Free for orders over' );
	} );

	test( 'a "free priority" coupon removes the fee', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );
		await page.locator( '#coupon_code' ).fill( wpp.seed.coupon );
		await page.locator( 'button[name="apply_coupon"]' ).click();
		await expect( page.locator( '.woocommerce-message, .woocommerce-notices-wrapper' ).first() ).toContainText( /applied/i );

		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#wpp-priority-section' ) ).toContainText( '(Free)' );
		await page.locator( '#priority_processing' ).check();
		await page.waitForLoadState( 'networkidle' );
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toHaveCount( 0 );
	} );

	test( 'an excluded product hides the option with an explanation', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await wpp.addToCart( page, wpp.seed.excluded_product_id );

		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 0 );
		await expect( page.locator( '.wpp-limit-notice' ) ).toContainText( 'not available for some of the products' );

		await page.goto( wpp.seed.block_checkout );
		await expect( page.locator( '.wpp-excluded-notice' ) ).toContainText( 'not available for some of the products' );
		await expect( page.locator( '.wpp-priority-section' ) ).toHaveCount( 0 );
	} );

	test( 'a percentage fee is clamped to the minimum and maximum', async ( { page, wpp } ) => {
		const section = page.locator( '#wpp-priority-section' );
		await wpp.addToCart( page );

		// 10% of $20 = $2, raised to the $5 minimum.
		await wpp.setOptions( { wpp_fee_type: 'percent', wpp_fee_percent: '10', wpp_fee_min: '5' } );
		await page.goto( wpp.seed.classic_checkout );
		await expect( section ).toContainText( '(+ $5.00)' );
		await page.locator( '#priority_processing' ).check();
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toContainText( '$5.00' );

		// 50% of $20 = $10, capped at the $6 maximum.
		await wpp.setOptions( { wpp_fee_percent: '50', wpp_fee_min: '0', wpp_fee_max: '6' } );
		await page.reload();
		await expect( section ).toContainText( '(+ $6.00)' );
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toContainText( '$6.00' );
	} );

	test( 'a product in a child of an excluded category hides the option', async ( { page, wpp } ) => {
		await wpp.addToCart( page, wpp.seed.category_product_id );
		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#wpp-priority-section' ) ).toBeVisible();

		await wpp.setOptions( { wpp_excluded_categories: [ String( wpp.seed.excluded_category_id ) ] } );
		await page.reload();
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 0 );
		await expect( page.locator( '.wpp-limit-notice' ) ).toContainText( 'not available for some of the products' );
	} );
} );
