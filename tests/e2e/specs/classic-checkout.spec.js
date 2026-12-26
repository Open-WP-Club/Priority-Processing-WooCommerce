// @ts-check
const { test, expect, fillClassicBilling } = require( '../fixtures' );

test.describe( 'Classic (shortcode) checkout', () => {
	test( 'toggling the checkbox adds and removes the fee', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		const section = page.locator( '#wpp-priority-section' );
		await expect( section ).toBeVisible();
		await expect( section ).toContainText( 'Express Options' );
		await expect( section ).toContainText( 'Priority processing + Express shipping' );
		await expect( section ).toContainText( '$7.50' );
		// The section is rendered once, even with Store API data hydrated on the page.
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 1 );

		const review = page.locator( '.woocommerce-checkout-review-order-table' );
		const feeRow = review.locator( 'tr.fee', { hasText: 'E2E Priority Fee' } );
		await expect( feeRow ).toHaveCount( 0 );

		await page.locator( '#priority_processing' ).check();
		await expect( feeRow ).toContainText( '$7.50' );
		await expect( review.locator( '.order-total' ) ).toContainText( '$27.50' );

		await page.locator( '#priority_processing' ).uncheck();
		await expect( feeRow ).toHaveCount( 0 );
		await expect( review.locator( '.order-total' ) ).toContainText( '$20.00' );
	} );

	test( 'a priority order keeps the fee, meta and thank-you notice', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await fillClassicBilling( page );
		await page.locator( '#priority_processing' ).check();
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toContainText( 'E2E Priority Fee' );

		// WooCommerce refreshes the review table (and payment box) after field changes.
		await page.waitForLoadState( 'networkidle' );
		await page.locator( '#payment_method_cod' ).check( { force: true } );
		await page.locator( '#place_order' ).click();

		await page.waitForURL( /order-received/ );
		await expect( page.getByText( 'Priority Processing Activated!' ) ).toBeVisible();

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( 'yes' );
		expect( order?.total ).toBe( 27.5 );
		expect( order?.fees ).toEqual( [ { name: 'E2E Priority Fee', total: 7.5, marked: true } ] );
	} );

	test( 'a regular order has no fee and no priority meta', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await fillClassicBilling( page );
		await page.waitForLoadState( 'networkidle' );
		await page.locator( '#payment_method_cod' ).check( { force: true } );
		await page.locator( '#place_order' ).click();

		await page.waitForURL( /order-received/ );
		await expect( page.getByText( 'Priority Processing Activated!' ) ).toHaveCount( 0 );

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( '' );
		expect( order?.fees ).toEqual( [] );
		expect( order?.total ).toBe( 20 );
	} );

	test( 'the section is hidden below the minimum order amount', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_min_order_amount: '50' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#billing_first_name' ) ).toBeVisible();
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 0 );
	} );

	test( 'the same-day cutoff notice is shown', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_cutoff_time: '23:59' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '.wpp-cutoff-notice' ) ).toContainText( /same-day priority/ );
	} );
} );
