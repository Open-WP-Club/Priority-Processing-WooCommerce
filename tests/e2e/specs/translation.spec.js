// @ts-check
const { test, expect } = require( '../fixtures' );

test.describe( 'Bulgarian translation (bg_BG)', () => {
	test.beforeEach( async ( { wpp } ) => {
		await wpp.setOptions( { wpp_e2e_locale: 'bg_BG' } );
	} );

	test( 'the free label is translated on the classic checkout', async ( { page, wpp } ) => {
		await wpp.setOptions( { wpp_free_threshold: '15' } );
		await wpp.addToCart( page );
		await page.goto( wpp.seed.classic_checkout );

		await expect( page.locator( '#wpp-priority-section' ) ).toContainText( '(Безплатно)' );
	} );

	test( 'the excluded-product notice is translated on both checkouts', async ( { page, wpp } ) => {
		const message = 'Приоритетната обработка не е достъпна за някои от продуктите в количката.';
		await wpp.addToCart( page, wpp.seed.excluded_product_id );

		await page.goto( wpp.seed.classic_checkout );
		await expect( page.locator( '.wpp-limit-notice' ) ).toHaveText( message );

		await page.goto( wpp.seed.block_checkout );
		await expect( page.locator( '.wpp-excluded-notice' ) ).toContainText( message );
	} );
} );
