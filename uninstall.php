<?php
/**
 * Plugin uninstall handler
 * Runs when the plugin is deleted from WP Admin → Plugins.
 * Removes all plugin options, transients, and scheduled events.
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.5.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Keep everything when the site owner chose to keep the data.
if ( 'yes' === get_option( 'wpp_keep_data' ) ) {
	return;
}

// Remove all plugin options.
$options = [
	'wpp_enabled',
	'wpp_fee_amount',
	'wpp_checkbox_label',
	'wpp_description',
	'wpp_fee_label',
	'wpp_section_title',
	'wpp_allowed_user_roles',
	'wpp_allow_guests',
	'wpp_min_order_amount',
	'wpp_cutoff_time',
	'wpp_cart_message_enabled',
	'wpp_cart_messages',
	'wpp_cart_message_mode',
	'wpp_cart_message_threshold',
	'wpp_product_message_enabled',
	'wpp_product_messages',
	'wpp_product_message_mode',
	'wpp_product_message_threshold',
	'wpp_account_badge_enabled',
	'wpp_account_badge_label',
	'wpp_account_badge_message',
	'wpp_daily_limit',
	'wpp_cart_button_enabled',
	'wpp_defaults_version',
	'wpp_fee_type',
	'wpp_fee_tax_status',
	'wpp_fee_tax_class',
	'wpp_fee_percent',
	'wpp_fee_min',
	'wpp_fee_max',
	'wpp_free_threshold',
	'wpp_free_roles',
	'wpp_excluded_categories',
	'wpp_working_days',
	'wpp_holidays',
	'wpp_dispatch_date_enabled',
	'wpp_sla_hours',
	'wpp_sort_priority_first',
	'wpp_refund_on_remove',
	'wpp_upgrade_enabled',
];

foreach ( $options as $option ) {
	delete_option( $option );
}

// Remove cached statistics and the overdue counter.
delete_transient( 'wpp_statistics_data' );
delete_transient( 'wpp_overdue_priority_count' );

// Remove the coupon ("Free priority processing") and product ("Exclude from priority processing") flags.
// Order meta is kept: it records which past orders were priority orders.
delete_post_meta_by_key( '_wpp_free_priority' );
delete_post_meta_by_key( '_wpp_exclude_priority' );

// Remove the per-day priority order counters (wpp_today_priority_count_YYYYMMDD).
global $wpdb;
$wpp_count_transients = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_wpp_today_priority_count_' ) . '%'
	)
);
foreach ( $wpp_count_transients as $wpp_option_name ) {
	delete_transient( substr( (string) $wpp_option_name, strlen( '_transient_' ) ) );
}

// Remove scheduled cron event.
wp_clear_scheduled_hook( 'wpp_daily_stats_refresh' );

delete_option( 'wpp_keep_data' );
