// @ts-check
const { test, expect } = require( '../fixtures' );

test.describe( 'Cart page toggle and messages', () => {
	test.beforeEach( async ( { wpp } ) => {
		await wpp.setOptions( { wpp_cart_button_enabled: '1' } );
	} );

	test( 'classic cart: the button adds and removes the fee', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );

		const totals = page.locator( '.cart_totals' );
		const button = page.locator( '[data-wpp-cart-toggle]' );
		await expect( button ).toHaveText( /Add Priority Processing.*\$7\.50/ );
		await expect( totals.locator( 'tr.fee' ) ).toHaveCount( 0 );

		await button.click();
		await expect( totals.locator( 'tr.fee', { hasText: 'E2E Priority Fee' } ) ).toContainText( '$7.50' );
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveText( /Remove Priority Processing/ );
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveAttribute( 'aria-pressed', 'true' );

		await page.locator( '[data-wpp-cart-toggle]' ).click();
		await expect( totals.locator( 'tr.fee' ) ).toHaveCount( 0 );
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveText( /Add Priority Processing/ );
	} );

	test( 'Cart Block: the button adds and removes the fee', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_cart );

		const fee = page.locator( '.wc-block-components-totals-fees', { hasText: 'E2E Priority Fee' } );
		const button = page.locator( '.wpp-cart-button-block [data-wpp-cart-toggle]' );
		await expect( button ).toHaveText( /Add Priority Processing.*\$7\.50/ );
		await expect( fee ).toHaveCount( 0 );

		await button.click();
		await expect( fee ).toContainText( '$7.50' );
		await expect( button ).toHaveText( /Remove Priority Processing/ );

		await button.click();
		await expect( fee ).toHaveCount( 0 );
		await expect( button ).toHaveText( /Add Priority Processing/ );
	} );

	test( 'the fee chosen on the cart carries over to checkout', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );
		await page.locator( '[data-wpp-cart-toggle]' ).click();
		await expect( page.locator( '.cart_totals tr.fee' ) ).toBeVisible();

		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '#priority_processing' ) ).toBeChecked();
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.fee' ) ).toContainText( '$7.50' );
	} );

	test( 'the button is not shown when it is switched off', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_cart_button_enabled: '0' } );
		await wpp.addToCart( page );

		await page.goto( wpp.seed.classic_cart );
		await expect( page.locator( '.cart_totals' ) ).toBeVisible();
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveCount( 0 );

		await page.goto( wpp.seed.block_cart );
		await expect( page.locator( '.wc-block-cart' ) ).toBeVisible();
		await expect( page.locator( '[data-wpp-cart-toggle]' ) ).toHaveCount( 0 );
	} );

	test( 'motivational messages show on the cart and product pages', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_cart_message_enabled: '1', wpp_product_message_enabled: '1' } );

		await page.goto( wpp.seed.product_url );
		await expect( page.locator( '.wpp-motivation-message' ) ).toHaveText( 'E2E product message' );

		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );
		await expect( page.locator( '.wpp-motivation-message' ) ).toHaveText( 'E2E cart message' );

		await page.goto( wpp.seed.block_cart );
		await expect( page.locator( '.wpp-cart-block-message .wpp-motivation-message' ) ).toHaveText( 'E2E cart message' );
	} );

	test( 'threshold mode shows the cart message only above the subtotal', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_cart_message_enabled: '1', wpp_cart_message_mode: 'threshold', wpp_cart_message_threshold: '50' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_cart );
		await expect( page.locator( '.cart_totals' ) ).toBeVisible();
		await expect( page.locator( '.wpp-motivation-message' ) ).toHaveCount( 0 );

		await wpp.setOptions( { wpp_cart_message_threshold: '10' } );
		await page.reload();
		await expect( page.locator( '.wpp-motivation-message' ) ).toHaveText( 'E2E cart message' );
	} );
} );
