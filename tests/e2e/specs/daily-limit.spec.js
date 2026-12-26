// @ts-check
const { test, expect } = require( '../fixtures' );

test.describe( 'Daily priority limit', () => {
	test.beforeEach( async ( { wpp } ) => {
		await wpp.setOptions( { wpp_daily_limit: '1', wpp_cart_button_enabled: '1' } );
		await wpp.createOrder( { priority: true } );
	} );

	test( 'classic checkout shows the sold-out notice instead of the option', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '.wpp-limit-notice' ) ).toHaveText( 'Priority slots for today are sold out' );
		await expect( page.locator( '#priority_processing' ) ).toHaveCount( 0 );
	} );

	test( 'Checkout Block shows the sold-out notice instead of the option', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );

		await expect( page.locator( '.wpp-limit-notice' ) ).toHaveText( 'Priority slots for today are sold out' );
		await expect( page.locator( '.wpp-priority-section' ) ).toHaveCount( 0 );
	} );

	test( 'the cart button is hidden and a crafted request is refused', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );
		await expect( page.locator( '.cart_totals' ) ).toBeVisible();
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveCount( 0 );

		// Even with a valid nonce the server must refuse to enable priority.
		await page.goto( wpp.seed.classic_checkout );
		const nonce = await page.evaluate( () => /** @type {any} */ ( window ).wppData?.nonce );
		expect( nonce ).toBeTruthy();
		const response = await page.request.post( '/wp-admin/admin-ajax.php', {
			form: { action: 'wpp_update_priority', nonce, priority_enabled: 'true' },
		} );
		expect( response.status() ).toBe( 403 );

		await page.reload();
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toHaveCount( 0 );
	} );

	test( 'raising the limit brings the option back', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_daily_limit: '2' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#priority_processing' ) ).toBeVisible();
		await expect( page.locator( '.wpp-limit-notice' ) ).toHaveCount( 0 );
	} );
} );
