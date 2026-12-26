// @ts-check
const { test, expect, fillClassicBilling } = require( '../fixtures' );

/** Store timezone in wp-env is UTC, so these match the server's idea of "today". */
const isoDay = ( /** @type {Date} */ date ) => String( ( ( date.getUTCDay() + 6 ) % 7 ) + 1 );
const ymd = ( /** @type {Date} */ date ) => date.toISOString().slice( 0, 10 );
const addDays = ( /** @type {number} */ days ) => new Date( Date.now() + days * 86_400_000 );

test.describe( 'Dispatch schedule', () => {
	test( 'the estimated dispatch date is shown at checkout and on the thank-you page', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_dispatch_date_enabled: '1' } );
		await wpp.addToCart( page );

		await page.goto( wpp.seed.block_checkout );
		await expect( page.locator( '.wpp-priority-section .wpp-dispatch-date' ) ).toContainText( 'Estimated dispatch with priority: today' );

		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#wpp-priority-section .wpp-dispatch-date' ) ).toContainText( 'Estimated dispatch with priority: today' );

		await fillClassicBilling( page );
		await page.locator( '#priority_processing' ).check();
		await page.waitForLoadState( 'networkidle' );
		await page.locator( '#payment_method_cod' ).check( { force: true } );
		await page.locator( '#place_order' ).click();
		await page.waitForURL( /order-received/ );
		await expect( page.locator( '.wpp-priority-thank-you' ) ).toContainText( 'Estimated dispatch: today' );

		const order = await wpp.latestOrder();
		expect( order?.dispatch_by ).toBe( ymd( new Date() ) );
	} );

	test( 'a holiday today moves dispatch to tomorrow', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_dispatch_date_enabled: '1', wpp_holidays: ymd( new Date() ) } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#wpp-priority-section .wpp-dispatch-date' ) ).toContainText( 'Estimated dispatch with priority: tomorrow' );
	} );

	test( 'the cutoff notice names the next working day on a day off', async ( { page, wpp } ) => {
		const nextWorkingDay = addDays( 3 );
		await wpp.setOptions( {
			wpp_cutoff_time: '23:59',
			wpp_working_days: [ isoDay( nextWorkingDay ) ],
		} );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		const weekday = nextWorkingDay.toLocaleDateString( 'en-US', { weekday: 'long', timeZone: 'UTC' } );
		const notice = page.locator( '#wpp-priority-section .wpp-cutoff-notice' );
		await expect( notice ).toContainText( `Priority orders placed now ship on ${ weekday }` );
		await expect( page.locator( '#wpp-countdown' ) ).toHaveCount( 0 );
	} );
} );
