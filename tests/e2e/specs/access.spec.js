// @ts-check
const { test, expect, fillClassicBilling } = require( '../fixtures' );

test.describe( 'Access and roles', () => {
	test( 'nothing is shown anywhere when the plugin is switched off', async ( { page, wpp } ) => {
		await wpp.setOptions( {
			wpp_enabled: '0',
			wpp_cart_button_enabled: '1',
			wpp_cart_message_enabled: '1',
			wpp_product_message_enabled: '1',
		} );

		await page.goto( wpp.seed.product_url );
		await expect( page.locator( '.single_add_to_cart_button' ) ).toBeVisible();
		await expect( page.locator( '.wpp-motivation-message' ) ).toHaveCount( 0 );

		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );
		await expect( page.locator( '.cart_totals' ) ).toBeVisible();
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveCount( 0 );
		await expect( page.locator( '.wpp-motivation-message' ) ).toHaveCount( 0 );

		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#billing_first_name' ) ).toBeVisible();
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 0 );

		await page.goto( wpp.seed.block_checkout );
		await expect( page.getByLabel( 'Email address' ) ).toBeVisible();
		await expect( page.locator( '.wpp-priority-section' ) ).toHaveCount( 0 );
	} );

	test( 'guests do not see the option on the classic checkout when guest access is off', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_allow_guests: '0' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#billing_first_name' ) ).toBeVisible();
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 0 );
	} );

	test( 'a customer outside the allowed roles cannot enable priority', async ( { page, wpp } ) => {
		await wpp.loginAsCustomer( page );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#wpp-priority-section' ) ).toBeVisible();
		const nonce = await page.evaluate( () => /** @type {any} */ ( window ).wppData?.nonce );
		expect( nonce ).toBeTruthy();

		await wpp.setOptions( { wpp_allowed_user_roles: [ 'subscriber' ] } );
		await page.reload();
		await expect( page.locator( '#billing_first_name' ) ).toBeVisible();
		await expect( page.locator( '#wpp-priority-section' ) ).toHaveCount( 0 );

		// A request crafted with a nonce obtained earlier is refused as well.
		const response = await page.request.post( '/wp-admin/admin-ajax.php', {
			form: { action: 'wpp_update_priority', nonce, priority_enabled: 'true' },
		} );
		expect( response.status() ).toBe( 403 );

		await page.reload();
		await expect( page.locator( '.woocommerce-checkout-review-order-table' ) ).toBeVisible();
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toHaveCount( 0 );
	} );

	test( 'a "free priority" role gets priority without the fee', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_free_roles: [ 'customer' ] } );
		await wpp.loginAsCustomer( page );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#wpp-priority-section' ) ).toContainText( '(Free)' );
		await fillClassicBilling( page );
		await page.locator( '#priority_processing' ).check();
		await page.waitForLoadState( 'networkidle' );
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toHaveCount( 0 );
		await page.locator( '#payment_method_cod' ).check( { force: true } );
		await page.locator( '#place_order' ).click();
		await page.waitForURL( /order-received/ );
		await expect( page.getByText( 'Priority Processing Activated!' ) ).toBeVisible();

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( 'yes' );
		expect( order?.fees ).toEqual( [] );
		expect( order?.total ).toBe( 20 );
	} );
} );
