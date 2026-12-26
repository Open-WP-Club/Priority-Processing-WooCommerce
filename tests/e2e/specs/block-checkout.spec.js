// @ts-check
const { test, expect } = require( '../fixtures' );

/** Fee line inside the Checkout Block order summary. */
const feeLine = ( /** @type {import('@playwright/test').Page} */ page ) =>
	page.locator( '.wc-block-components-totals-fees', { hasText: 'E2E Priority Fee' } );

const footerTotal = ( /** @type {import('@playwright/test').Page} */ page ) =>
	page.locator( '.wc-block-components-totals-footer-item' );

test.describe( 'Checkout Block', () => {
	test( 'toggling the checkbox adds and removes the fee', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );

		const section = page.locator( '.wpp-priority-section' );
		await expect( section ).toBeVisible();
		await expect( section ).toContainText( 'Express Options' );
		await expect( section ).toContainText( '$7.50' );

		const checkbox = section.getByRole( 'checkbox' );
		await expect( feeLine( page ) ).toHaveCount( 0 );

		await checkbox.check();
		await expect( feeLine( page ) ).toContainText( '$7.50' );
		await expect( footerTotal( page ) ).toContainText( '$27.50' );

		await checkbox.uncheck();
		await expect( feeLine( page ) ).toHaveCount( 0 );
		await expect( footerTotal( page ) ).toContainText( '$20.00' );
	} );

	test( 'the checkbox state survives a reload', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );

		await page.locator( '.wpp-priority-section' ).getByRole( 'checkbox' ).check();
		await expect( feeLine( page ) ).toBeVisible();

		await page.reload();
		await expect( page.locator( '.wpp-priority-section' ).getByRole( 'checkbox' ) ).toBeChecked();
		await expect( feeLine( page ) ).toContainText( '$7.50' );
	} );

	test( 'a priority order placed through the block is saved with fee and meta', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );
		// Wait for the Checkout Block to hydrate before typing.
		await expect( page.locator( '.wpp-priority-section' ) ).toBeVisible();
		// Toggle before typing: a cart update racing WooCommerce's own debounced
		// address push can return the stale address (a WooCommerce core race).
		await page.locator( '.wpp-priority-section' ).getByRole( 'checkbox' ).check();
		await expect( feeLine( page ) ).toBeVisible();
		await page.waitForLoadState( 'networkidle' );

		await page.getByLabel( 'Email address' ).fill( 'e2e@example.com' );
		await page.getByLabel( 'First name' ).fill( 'E2E' );
		await page.getByLabel( 'Last name' ).fill( 'Customer' );
		await page.getByLabel( 'Address', { exact: true } ).fill( '1 Test Street' );
		await page.getByLabel( 'City' ).fill( 'Los Angeles' );
		await page.getByLabel( /ZIP Code|Postal code/ ).fill( '90001' );

		await page.getByRole( 'button', { name: /Place order/i } ).click();
		await page.waitForURL( /order-received/ );

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( 'yes' );
		expect( order?.total ).toBe( 27.5 );
		expect( order?.fees ).toEqual( [ { name: 'E2E Priority Fee', total: 7.5, marked: true } ] );
	} );

	test( 'a regular block order has no fee and no priority meta', async ( { page, wpp } ) => {
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );
		await expect( page.locator( '.wpp-priority-section' ) ).toBeVisible();
		await page.waitForLoadState( 'networkidle' );

		await page.getByLabel( 'Email address' ).fill( 'e2e@example.com' );
		await page.getByLabel( 'First name' ).fill( 'E2E' );
		await page.getByLabel( 'Last name' ).fill( 'Customer' );
		await page.getByLabel( 'Address', { exact: true } ).fill( '1 Test Street' );
		await page.getByLabel( 'City' ).fill( 'Los Angeles' );
		await page.getByLabel( /ZIP Code|Postal code/ ).fill( '90001' );

		await page.getByRole( 'button', { name: /Place order/i } ).click();
		await page.waitForURL( /order-received/ );

		const order = await wpp.latestOrder();
		expect( order?.priority ).toBe( '' );
		expect( order?.fees ).toEqual( [] );
		expect( order?.total ).toBe( 20 );
	} );

	test( 'guests do not see the option when guest access is off', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_allow_guests: '0' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.block_checkout );

		await expect( page.getByLabel( 'Email address' ) ).toBeVisible();
		await expect( page.locator( '.wpp-priority-section' ) ).toHaveCount( 0 );
	} );
} );
