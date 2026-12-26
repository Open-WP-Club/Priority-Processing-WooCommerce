<?php
/**
 * Integration tests for the 1.10 features (fee rules, schedule, SLA, orders list
 * sorting, post-purchase upgrade, refunds) inside the wp-env WordPress/WooCommerce container.
 *
 * Run with: pnpm run test:integration
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'This test must be run through WP-CLI.' );
}

function wpp_extras_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	WP_CLI::log( 'PASS: ' . $message );
}

$option_names = array(
	'wpp_enabled', 'wpp_allow_guests', 'wpp_min_order_amount', 'wpp_daily_limit', 'wpp_fee_amount', 'wpp_fee_type',
	'wpp_fee_percent', 'wpp_fee_min', 'wpp_fee_max', 'wpp_free_threshold', 'wpp_free_roles', 'wpp_excluded_categories',
	'wpp_working_days', 'wpp_holidays', 'wpp_cutoff_time', 'wpp_sla_hours', 'wpp_sort_priority_first',
	'wpp_refund_on_remove', 'wpp_upgrade_enabled', 'wpp_allowed_user_roles',
);
$missing   = '__wpp_missing_option__';
$originals = array();
foreach ( $option_names as $option_name ) {
	$originals[ $option_name ] = get_option( $option_name, $missing );
}
$cleanup_orders = array();
$cleanup_posts  = array();
$cleanup_terms  = array();
$user_id        = 0;
$previous_user  = get_current_user_id();

/** Persisted order with one product line. */
function wpp_extras_order( WC_Product $product, int $qty, string $status = 'processing', int $customer = 0 ): WC_Order {
	$order = wc_create_order( array( 'customer_id' => $customer ) );
	$order->add_product( $product, $qty );
	$order->set_payment_method( 'cod' );
	$order->calculate_totals();
	$order->set_status( $status );
	$order->save();
	return $order;
}

try {
	$plugin = WooCommerce_Priority_Processing::instance();
	update_option( 'wpp_enabled', '1' );
	update_option( 'wpp_allow_guests', '1' );
	update_option( 'wpp_min_order_amount', '0' );
	update_option( 'wpp_daily_limit', '0' );
	update_option( 'wpp_fee_amount', '5' );
	update_option( 'wpp_fee_type', 'fixed' );
	update_option( 'wpp_free_threshold', '0' );
	update_option( 'wpp_excluded_categories', array() );
	update_option( 'wpp_cutoff_time', '' );
	update_option( 'wpp_working_days', Core_Schedule::ALL_DAYS );
	update_option( 'wpp_holidays', '' );
	wp_set_current_user( 0 );

	$product = new WC_Product_Simple();
	$product->set_name( 'WPP extras product' );
	$product->set_regular_price( '40' );
	$product->set_virtual( true );
	$product->save();
	$cleanup_posts[] = $product->get_id();

	if ( ! WC()->session ) {
		WC()->initialize_session();
	}
	if ( ! WC()->cart ) {
		WC()->initialize_cart();
	}
	WC()->cart->empty_cart();
	WC()->cart->add_to_cart( $product->get_id(), 1 );
	WC()->session->set( 'priority_processing', true );

	// -- Fee rules -------------------------------------------------------------------
	update_option( 'wpp_fee_type', 'percent' );
	update_option( 'wpp_fee_percent', '10' );
	wpp_extras_assert( 4.0 === Core_Fee::get_cart_amount(), 'A 10% fee on a 40.00 cart is 4.00.' );
	WC()->cart->calculate_totals();
	$fees = array_values( WC()->cart->get_fees() );
	wpp_extras_assert( 1 === count( $fees ) && 4.0 === (float) $fees[0]->amount, 'The cart gets the percentage fee line.' );

	update_option( 'wpp_fee_min', '6' );
	wpp_extras_assert( 6.0 === Core_Fee::get_cart_amount(), 'The minimum fee applies to small percentage fees.' );
	update_option( 'wpp_fee_min', '0' );

	update_option( 'wpp_free_threshold', '30' );
	WC()->cart->calculate_totals();
	$data = $plugin->frontend_blocks->extend_checkout_data();
	wpp_extras_assert( 0.0 === Core_Fee::get_cart_amount() && true === $data['fee_is_free'], 'Priority is free above the subtotal threshold (Checkout Block data says so).' );
	wpp_extras_assert( 0 === count( WC()->cart->get_fees() ), 'A free priority adds no fee line.' );
	update_option( 'wpp_free_threshold', '1000' );
	wpp_extras_assert( str_contains( Core_Fee::get_free_hint(), '1,000' ), 'Below the threshold the shopper gets a "free over" hint.' );
	update_option( 'wpp_free_threshold', '0' );

	$coupon = new WC_Coupon();
	$coupon->set_code( 'wppfree' . wp_rand( 1000, 9999 ) );
	$coupon->set_amount( 0 );
	$coupon->update_meta_data( Core_Fee::COUPON_META, 'yes' );
	$coupon->save();
	$cleanup_posts[] = $coupon->get_id();
	WC()->cart->apply_coupon( $coupon->get_code() );
	wpp_extras_assert( Core_Fee::FREE_COUPON === Core_Fee::get_free_reason_for_cart(), 'A coupon marked "Free priority processing" makes priority free.' );
	WC()->cart->remove_coupons();

	// -- Exclusions ---------------------------------------------------------------------
	update_post_meta( $product->get_id(), Core_Fee::PRODUCT_META, 'yes' );
	wpp_extras_assert( Core_Fee::cart_has_excluded_items() && ! Core_Permissions::can_enable_priority_processing(), 'An excluded product blocks priority for the whole cart.' );
	$data = $plugin->frontend_blocks->extend_checkout_data();
	wpp_extras_assert( false === $data['enabled'] && '' !== $data['excluded_message'], 'The Checkout Block hides the option and explains why.' );
	delete_post_meta( $product->get_id(), Core_Fee::PRODUCT_META );

	$parent_term = wp_insert_term( 'WPP excluded ' . wp_rand(), 'product_cat' );
	$child_term  = wp_insert_term( 'WPP child ' . wp_rand(), 'product_cat', array( 'parent' => $parent_term['term_id'] ) );
	$cleanup_terms = array( $child_term['term_id'], $parent_term['term_id'] );
	wp_set_object_terms( $product->get_id(), array( (int) $child_term['term_id'] ), 'product_cat' );
	update_option( 'wpp_excluded_categories', array( (string) $parent_term['term_id'] ) );
	clean_term_cache( $parent_term['term_id'], 'product_cat' );
	wpp_extras_assert( Core_Fee::cart_has_excluded_items(), 'A product in a subcategory of an excluded category is excluded.' );
	update_option( 'wpp_excluded_categories', array() );
	wpp_extras_assert( Core_Permissions::can_enable_priority_processing(), 'Without exclusions priority is available again.' );

	WC()->cart->empty_cart();
	WC()->session->set( 'priority_processing', false );

	// -- Admin add: fee rules and dispatch date --------------------------------------------
	wp_set_current_user( 1 );
	$order = wpp_extras_order( $product, 2 );
	$cleanup_orders[] = $order;
	wpp_extras_assert( $plugin->core_orders->apply_priority_change( $order, 'add' ), 'Admin can add priority to an order.' );
	$order = wc_get_order( $order->get_id() );
	wpp_extras_assert( 8.0 === (float) $order->get_meta( '_priority_fee_amount' ), 'The admin-added fee follows the percentage rule (10% of 80.00).' );
	wpp_extras_assert( (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $order->get_meta( Core_Schedule::DISPATCH_META ) ), 'A dispatch date is stored on the order.' );
	update_option( 'wpp_fee_type', 'fixed' );

	// -- Refund on removal --------------------------------------------------------------------
	update_option( 'wpp_refund_on_remove', '1' );
	$paid = wpp_extras_order( $product, 1, 'on-hold' );
	$cleanup_orders[] = $paid;
	$plugin->core_orders->apply_priority_change( $paid, 'add' );
	$paid = wc_get_order( $paid->get_id() );
	wpp_extras_assert( ! Core_Orders::refund_applies( $paid ), 'An unpaid (on-hold) order is not refunded.' );
	$paid->set_status( 'processing' );
	$paid->set_date_paid( time() );
	$paid->save();
	$paid       = wc_get_order( $paid->get_id() );
	$paid_total = (float) $paid->get_total();
	wpp_extras_assert( Core_Orders::refund_applies( $paid ), 'A paid order with the setting on is refunded.' );
	$plugin->core_orders->apply_priority_change( $paid, 'remove' );
	$paid = wc_get_order( $paid->get_id() );
	wpp_extras_assert( 'yes' !== $paid->get_meta( '_priority_processing' ), 'Removing priority clears the flag.' );
	wpp_extras_assert( 5.0 === (float) $paid->get_total_refunded(), 'The fee (5.00) is refunded.' );
	wpp_extras_assert( $paid_total === (float) $paid->get_total() && 1 === count( $paid->get_fees() ), 'The paid fee line and the order total stay as paid.' );
	$notes = wc_get_order_notes( array( 'order_id' => $paid->get_id() ) );
	wpp_extras_assert( (bool) array_filter( $notes, static fn( $n ) => str_contains( $n->content, 'manually' ) ), 'Cash on delivery cannot refund automatically, so the note asks for a manual refund.' );

	update_option( 'wpp_refund_on_remove', '0' );
	$plain = wpp_extras_order( $product, 1 );
	$cleanup_orders[] = $plain;
	$plugin->core_orders->apply_priority_change( $plain, 'add' );
	$plugin->core_orders->apply_priority_change( wc_get_order( $plain->get_id() ), 'remove' );
	$plain = wc_get_order( $plain->get_id() );
	wpp_extras_assert( 0 === count( $plain->get_fees() ) && 0.0 === (float) $plain->get_total_refunded(), 'With the setting off the fee line is deleted, as before.' );

	// -- Post-purchase upgrade ----------------------------------------------------------------------
	$user_id = wp_insert_user( array( 'user_login' => 'wpp_upgrade_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'customer' ) );
	update_option( 'wpp_allowed_user_roles', array( 'customer' ) );
	$own = wpp_extras_order( $product, 1, 'processing', $user_id );
	$cleanup_orders[] = $own;
	update_option( 'wpp_upgrade_enabled', '0' );
	wpp_extras_assert( 'disabled' === Frontend_Upgrade::get_ineligibility_reason( $own, $user_id ), 'Upgrades are off by default.' );
	update_option( 'wpp_upgrade_enabled', '1' );
	wpp_extras_assert( '' === Frontend_Upgrade::get_ineligibility_reason( $own, $user_id ), 'The owner can upgrade a Processing order.' );
	wpp_extras_assert( 'owner' === Frontend_Upgrade::get_ineligibility_reason( $own, 1 ), 'Somebody else cannot.' );

	$upgrade = Frontend_Upgrade::create_upgrade_order( $own, Core_Fee::get_order_amount( $own ) );
	$cleanup_orders[] = $upgrade;
	wpp_extras_assert( 'pending' === $upgrade->get_status() && 5.0 === (float) $upgrade->get_subtotal() + (float) $upgrade->get_total_fees() && $own->get_id() === (int) $upgrade->get_meta( Frontend_Upgrade::UPGRADE_META ), 'The upgrade order holds only the fee and points to the original order.' );
	wpp_extras_assert( Frontend_Upgrade::get_pending_upgrade( wc_get_order( $own->get_id() ) )?->get_id() === $upgrade->get_id(), 'The pending upgrade is remembered, so a second click reuses it.' );

	$upgrade->set_date_paid( time() );
	$upgrade->set_status( 'processing' );
	$upgrade->save();
	$own     = wc_get_order( $own->get_id() );
	$upgrade = wc_get_order( $upgrade->get_id() );
	wpp_extras_assert( 'yes' === $own->get_meta( '_priority_processing' ) && 5.0 === (float) $own->get_meta( '_priority_fee_amount' ), 'Paying the upgrade order makes the original order a priority order.' );
	wpp_extras_assert( $upgrade->get_id() === (int) $own->get_meta( Frontend_Upgrade::PARENT_META ) && '' === $own->get_meta( Frontend_Upgrade::PENDING_META ), 'The original order links the paid upgrade order.' );
	wpp_extras_assert( 'completed' === $upgrade->get_status(), 'The fee-only upgrade order is completed (nothing ships).' );
	wpp_extras_assert( 'already_priority' === Frontend_Upgrade::get_ineligibility_reason( $own, $user_id ), 'An upgraded order cannot be upgraded again.' );

	update_option( 'wpp_refund_on_remove', '1' );
	$plugin->core_orders->apply_priority_change( $own, 'remove' );
	$upgrade = wc_get_order( $upgrade->get_id() );
	wpp_extras_assert( (float) $upgrade->get_total() === (float) $upgrade->get_total_refunded(), 'Removing an upgraded priority refunds the upgrade order.' );
	update_option( 'wpp_refund_on_remove', '0' );

	// -- SLA ------------------------------------------------------------------------------------------
	update_option( 'wpp_sla_hours', '24' );
	$late = wpp_extras_order( $product, 1 );
	$late->update_meta_data( '_priority_processing', 'yes' );
	$late->set_date_created( time() - 30 * HOUR_IN_SECONDS );
	$late->save();
	$fresh = wpp_extras_order( $product, 1 );
	$fresh->update_meta_data( '_priority_processing', 'yes' );
	$fresh->save();
	$cleanup_orders[] = $late;
	$cleanup_orders[] = $fresh;
	Core_Sla::flush_cache();
	wpp_extras_assert( Core_Sla::count_overdue() >= 1 && Core_Sla::is_overdue( wc_get_order( $late->get_id() ) ) && ! Core_Sla::is_overdue( wc_get_order( $fresh->get_id() ) ), 'A priority order waiting 30 hours is overdue with a 24-hour goal.' );

	$list = new Admin_Order_List( $plugin->core_orders );
	$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	if ( $hpos ) {
		$_GET['wpp_priority_filter'] = 'overdue';
		$found = wc_get_orders( $list->filter_hpos_query_args( array( 'limit' => -1, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ) ) ) );
		unset( $_GET['wpp_priority_filter'] );
		wpp_extras_assert( in_array( $late->get_id(), $found, true ) && ! in_array( $fresh->get_id(), $found, true ), 'The "Overdue priority" filter lists only overdue orders.' );

		// -- Open priority orders first ------------------------------------------------------------
		$newest = wpp_extras_order( $product, 1 );
		$cleanup_orders[] = $newest;
		update_option( 'wpp_sort_priority_first', '1' );
		$sorted = wc_get_orders( $list->filter_hpos_query_args( array( 'limit' => 50, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) ) );
		$plain  = wc_get_orders( array( 'limit' => 50, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
		wpp_extras_assert( array_search( $late->get_id(), $sorted, true ) < array_search( $newest->get_id(), $sorted, true ), 'With sorting on, an older open priority order is listed above a newer regular one.' );
		wpp_extras_assert( array_search( $late->get_id(), $plain, true ) > array_search( $newest->get_id(), $plain, true ), 'Other order queries keep their normal order.' );
		update_option( 'wpp_sort_priority_first', '0' );
	} else {
		WP_CLI::log( 'Legacy order storage: HPOS filter and sorting checks skipped.' );
	}
	update_option( 'wpp_sla_hours', '0' );

	// -- Statistics -------------------------------------------------------------------------------------
	$done = wpp_extras_order( $product, 1 );
	$done->update_meta_data( '_priority_processing', 'yes' );
	$done->update_meta_data( '_priority_fee_amount', 5 );
	$done->set_date_created( time() - 3 * HOUR_IN_SECONDS );
	$done->set_status( 'completed' );
	$done->set_date_completed( time() );
	$done->save();
	$cleanup_orders[] = $done;
	$stats = $plugin->core_statistics->get_statistics( true );
	wpp_extras_assert( is_float( $stats['avg_priority_hours'] ) && $stats['avg_priority_hours'] > 0, 'Average priority completion time is calculated.' );
	wpp_extras_assert( $stats['month_priority_revenue'] >= 5.0 && $stats['priority_rate_30d'] > 0, 'Monthly fee revenue and the 30-day priority rate are calculated.' );

	// -- Settings ----------------------------------------------------------------------------------------
	$page = null;
	foreach ( apply_filters( 'woocommerce_get_settings_pages', array() ) as $candidate ) {
		if ( 'priority-processing' === $candidate->get_id() ) {
			$page = $candidate;
		}
	}
	$post_backup = $_POST;
	$_POST       = array(
		'wpp_fee_type'       => 'percent',
		'wpp_fee_percent'    => '150',
		'wpp_free_roles'     => array( 'customer', 'no_such_role' ),
	);
	WC_Admin_Settings::save_fields( $page->get_settings_for_section( 'pricing' ) );
	$_POST = array( 'wpp_working_days' => array( '1', '2', '3', '4', '5' ), 'wpp_holidays' => "12-25\nnot a date" );
	WC_Admin_Settings::save_fields( $page->get_settings_for_section( 'schedule' ) );
	$_POST = $post_backup;
	wpp_extras_assert( 'percent' === get_option( 'wpp_fee_type' ) && '100' === (string) get_option( 'wpp_fee_percent' ), 'Fee rules save through WooCommerce with the percentage capped at 100.' );
	wpp_extras_assert( array( 'customer' ) === get_option( 'wpp_free_roles' ), 'Unknown roles are dropped.' );
	wpp_extras_assert( array( '1', '2', '3', '4', '5' ) === get_option( 'wpp_working_days' ) && '12-25' === get_option( 'wpp_holidays' ), 'Working days and holidays save cleaned up.' );

	WP_CLI::success( 'WooCommerce Priority Processing 1.10 feature integration tests passed.' );
} finally {
	wp_set_current_user( $previous_user );
	unset( $_GET['wpp_priority_filter'] );
	foreach ( $cleanup_orders as $order ) {
		if ( $order instanceof WC_Order ) {
			foreach ( $order->get_refunds() as $refund ) {
				$refund->delete( true );
			}
			$order->delete( true );
		}
	}
	if ( WC()->cart ) {
		WC()->cart->empty_cart();
	}
	if ( WC()->session ) {
		WC()->session->set( 'priority_processing', false );
	}
	foreach ( $cleanup_posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $cleanup_terms as $term_id ) {
		wp_delete_term( $term_id, 'product_cat' );
	}
	if ( $user_id ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user_id );
	}
	foreach ( $originals as $option_name => $original_value ) {
		if ( $missing === $original_value ) {
			delete_option( $option_name );
		} else {
			update_option( $option_name, $original_value );
		}
	}
	Core_Limits::flush_cache();
	Core_Sla::flush_cache();
}
