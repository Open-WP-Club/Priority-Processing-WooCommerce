<?php
/**
 * Local wp-env helpers for the e2e suite.
 *
 * Mapped into wp-content/mu-plugins by .wp-env.json; it lives under tests/, so
 * it is never shipped in the release zip.
 *
 * - WooCommerce 11.4 needs slightly more than the 128M WP-CLI default to boot,
 *   which made `wp-env start` fail before wp-config constants were written.
 * - Keeps the store out of "coming soon" mode so tests can browse it.
 * - Exposes admin-only REST routes (wpp-e2e/v1) that the Playwright tests use
 *   to seed data and set options quickly instead of shelling out to WP-CLI.
 *
 * @package WooCommerce_Priority_Processing
 */

if ( wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) < 512 * MB_IN_BYTES ) {
	ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
}

add_filter( 'pre_option_woocommerce_coming_soon', static fn() => 'no' );

// Lets a test switch the storefront language (wpp_e2e_locale, e.g. bg_BG).
add_filter(
	'locale',
	static function ( $locale ) {
		$override = (string) get_option( 'wpp_e2e_locale', '' );
		return '' !== $override ? $override : $locale;
	}
);

add_action(
	'rest_api_init',
	static function () {
		$admin_only = static fn() => current_user_can( 'manage_options' );

		register_rest_route(
			'wpp-e2e/v1',
			'/setup',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin_only,
				'callback'            => 'wpp_e2e_setup',
			)
		);
		register_rest_route(
			'wpp-e2e/v1',
			'/options',
			array(
				'methods'             => 'POST',
				'permission_callback' => $admin_only,
				'callback'            => 'wpp_e2e_set_options',
			)
		);
		register_rest_route(
			'wpp-e2e/v1',
			'/orders',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => $admin_only,
					'callback'            => 'wpp_e2e_create_order',
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => $admin_only,
					'callback'            => 'wpp_e2e_delete_orders',
				),
			)
		);
		register_rest_route(
			'wpp-e2e/v1',
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin_only,
				'callback'            => 'wpp_e2e_get_order',
			)
		);
		register_rest_route(
			'wpp-e2e/v1',
			'/orders/latest',
			array(
				'methods'             => 'GET',
				'permission_callback' => $admin_only,
				'callback'            => static function () {
					$ids = wc_get_orders( array( 'limit' => 1, 'orderby' => 'id', 'order' => 'DESC', 'return' => 'ids' ) );
					return $ids ? wpp_e2e_order_payload( wc_get_order( $ids[0] ) ) : null;
				},
			)
		);
	}
);

/**
 * Create the product, pages and store settings the tests rely on (idempotent).
 */
function wpp_e2e_setup(): array {
	update_option( 'woocommerce_currency', 'USD' );
	update_option( 'woocommerce_default_country', 'US:CA' );
	update_option( 'woocommerce_calc_taxes', 'no' );
	update_option( 'woocommerce_enable_guest_checkout', 'yes' );
	update_option( 'woocommerce_enable_checkout_login_reminder', 'no' );
	update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Cash on delivery' ) );

	$product_id = wc_get_product_id_by_sku( 'wpp-e2e' );
	if ( ! $product_id ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'WPP E2E Product' );
		$product->set_sku( 'wpp-e2e' );
		$product->set_regular_price( '20' );
		$product->set_virtual( true );
		$product->set_status( 'publish' );
		$product_id = $product->save();
	}

	// A product that is excluded from priority processing (product checkbox).
	$excluded_id = wc_get_product_id_by_sku( 'wpp-e2e-excluded' );
	if ( ! $excluded_id ) {
		$excluded = new WC_Product_Simple();
		$excluded->set_name( 'WPP E2E Made To Order' );
		$excluded->set_sku( 'wpp-e2e-excluded' );
		$excluded->set_regular_price( '20' );
		$excluded->set_virtual( true );
		$excluded->set_status( 'publish' );
		$excluded_id = $excluded->save();
	}
	update_post_meta( $excluded_id, '_wpp_exclude_priority', 'yes' );

	// A product in a child category, for the excluded-categories rule (parent excluded).
	$parent_cat = term_exists( 'wpp-e2e-made-to-order', 'product_cat' ) ?: wp_insert_term( 'WPP E2E Made To Order', 'product_cat', array( 'slug' => 'wpp-e2e-made-to-order' ) );
	$parent_cat_id = (int) $parent_cat['term_id'];
	$child_cat = term_exists( 'wpp-e2e-custom-prints', 'product_cat' ) ?: wp_insert_term( 'WPP E2E Custom Prints', 'product_cat', array( 'slug' => 'wpp-e2e-custom-prints', 'parent' => $parent_cat_id ) );
	$child_cat_id = (int) $child_cat['term_id'];
	$category_product_id = wc_get_product_id_by_sku( 'wpp-e2e-category' );
	if ( ! $category_product_id ) {
		$category_product = new WC_Product_Simple();
		$category_product->set_name( 'WPP E2E Custom Print' );
		$category_product->set_sku( 'wpp-e2e-category' );
		$category_product->set_regular_price( '20' );
		$category_product->set_virtual( true );
		$category_product->set_status( 'publish' );
		$category_product_id = $category_product->save();
	}
	wp_set_object_terms( $category_product_id, array( $child_cat_id ), 'product_cat' );

	// A coupon that makes priority free.
	if ( ! wc_get_coupon_id_by_code( 'wppfreeprio' ) ) {
		$coupon = new WC_Coupon();
		$coupon->set_code( 'wppfreeprio' );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( 0 );
		$coupon->update_meta_data( '_wpp_free_priority', 'yes' );
		$coupon->save();
	}

	// A customer account for the My Account upgrade flow.
	$customer = get_user_by( 'login', 'wpp_e2e_customer' );
	$customer_id = $customer ? $customer->ID : wp_insert_user(
		array(
			'user_login' => 'wpp_e2e_customer',
			'user_pass'  => 'wpp-e2e-pass',
			'user_email' => 'wpp-e2e-customer@example.com',
			'role'       => 'customer',
		)
	);

	$pages = array(
		'wpp-classic-checkout' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->',
		'wpp-classic-cart'     => '<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->',
	);
	$urls  = array();
	foreach ( $pages as $slug => $content ) {
		$page    = get_page_by_path( $slug );
		$page_id = $page ? $page->ID : wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_content' => $content,
			)
		);
		$urls[ $slug ] = get_permalink( $page_id );
	}

	return array(
		'product_id'      => $product_id,
		'excluded_product_id' => $excluded_id,
		'category_product_id' => $category_product_id,
		'excluded_category_id' => $parent_cat_id,
		'customer_id'     => $customer_id,
		'customer_login'  => 'wpp_e2e_customer',
		'customer_pass'   => 'wpp-e2e-pass',
		'coupon'          => 'wppfreeprio',
		'my_account'      => wc_get_page_permalink( 'myaccount' ),
		'product_url'     => get_permalink( $product_id ),
		'classic_checkout' => $urls['wpp-classic-checkout'],
		'classic_cart'    => $urls['wpp-classic-cart'],
		'block_checkout'  => wc_get_checkout_url(),
		'block_cart'      => wc_get_cart_url(),
	);
}

/**
 * Update plugin (wpp_*) options and drop cached counters.
 */
function wpp_e2e_set_options( WP_REST_Request $request ): array {
	$updated = array();
	foreach ( (array) $request->get_json_params() as $name => $value ) {
		if ( ! str_starts_with( (string) $name, 'wpp_' ) ) {
			continue;
		}
		update_option( $name, $value );
		$updated[ $name ] = get_option( $name );
	}
	if ( class_exists( 'Core_Limits' ) ) {
		Core_Limits::flush_cache();
	}
	if ( class_exists( 'Core_Sla' ) ) {
		Core_Sla::flush_cache();
	}
	return $updated;
}

/**
 * Create an order for the e2e product, optionally with priority.
 */
function wpp_e2e_create_order( WP_REST_Request $request ): array {
	$order = wc_create_order( array( 'customer_id' => (int) $request->get_param( 'customer_id' ) ) );
	$order->add_product( wc_get_product( wc_get_product_id_by_sku( 'wpp-e2e' ) ), 1 );
	$order->set_billing_email( 'e2e@example.com' );
	$order->set_billing_first_name( 'E2E' );
	$order->set_billing_last_name( 'Customer' );
	$order->set_payment_method( 'cod' );
	$order->set_payment_method_title( 'Cash on delivery' );
	$order->calculate_totals();
	$order->set_status( (string) ( $request->get_param( 'status' ) ?: 'processing' ) );
	if ( $request->get_param( 'hours_ago' ) ) {
		$order->set_date_created( time() - (int) $request->get_param( 'hours_ago' ) * HOUR_IN_SECONDS );
	}
	if ( $request->get_param( 'paid' ) ) {
		$order->set_date_paid( time() );
	}
	$order->save();

	if ( $request->get_param( 'priority' ) ) {
		WooCommerce_Priority_Processing::instance()->core_orders->apply_priority_change( $order, 'add' );
	}
	if ( class_exists( 'Core_Limits' ) ) {
		Core_Limits::flush_cache();
	}
	if ( class_exists( 'Core_Sla' ) ) {
		Core_Sla::flush_cache();
	}

	return wpp_e2e_order_payload( wc_get_order( $order->get_id() ) );
}

/**
 * Delete every order so each test starts from a clean daily count.
 */
function wpp_e2e_delete_orders(): array {
	$ids = wc_get_orders( array( 'limit' => -1, 'status' => 'any', 'return' => 'ids' ) );
	foreach ( $ids as $id ) {
		$order = wc_get_order( $id );
		if ( $order ) {
			$order->delete( true );
		}
	}
	if ( class_exists( 'Core_Limits' ) ) {
		Core_Limits::flush_cache();
	}
	delete_transient( 'wpp_statistics_data' );
	// Logged-in carts persist between tests; start the e2e customer with an empty one.
	$customer = get_user_by( 'login', 'wpp_e2e_customer' );
	if ( $customer ) {
		global $wpdb;
		delete_user_meta( $customer->ID, '_woocommerce_persistent_cart_' . get_current_blog_id() );
		$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => (string) $customer->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( (string) $customer->ID, 'wc_session_id' );
	}
	if ( class_exists( 'Core_Sla' ) ) {
		Core_Sla::flush_cache();
	}
	return array( 'deleted' => count( $ids ) );
}

function wpp_e2e_get_order( WP_REST_Request $request ): ?array {
	$order = wc_get_order( (int) $request['id'] );
	return $order ? wpp_e2e_order_payload( $order ) : null;
}

function wpp_e2e_order_payload( WC_Order $order ): array {
	$fees = array();
	foreach ( $order->get_fees() as $fee ) {
		$fees[] = array(
			'name'   => $fee->get_name(),
			'total'  => (float) $fee->get_total(),
			'marked' => $fee->get_meta( '_wpp_priority_fee' ) === 'yes',
		);
	}
	return array(
		'id'       => $order->get_id(),
		'status'   => $order->get_status(),
		'total'    => (float) $order->get_total(),
		'priority' => $order->get_meta( '_priority_processing' ),
		'fees'     => $fees,
		'edit_url' => $order->get_edit_order_url(),
		'refunded' => (float) $order->get_total_refunded(),
		'fee_amount' => (float) $order->get_meta( '_priority_fee_amount' ),
		'dispatch_by' => (string) $order->get_meta( '_wpp_dispatch_by' ),
		'upgrade_order' => (int) $order->get_meta( '_wpp_upgrade_order_id' ),
		'created_via' => $order->get_created_via(),
		'view_url' => $order->get_view_order_url(),
	);
}
