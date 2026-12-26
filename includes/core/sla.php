<?php
/**
 * Priority SLA tracking
 *
 * Flags open priority orders (Processing / On hold) that have been waiting
 * longer than the configured number of hours, and warns in the admin.
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.10.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Core_Sla {

	/** Statuses in which an order is still waiting to be handled. */
	public const OPEN_STATUSES = array( 'processing', 'on-hold' );

	private const CACHE_KEY = 'wpp_overdue_priority_count';
	private const CACHE_TTL = 300;

	/**
	 * Register the admin notice and cache invalidation.
	 */
	public function __construct() {
		add_action( 'admin_notices', array( $this, 'render_admin_notice' ) );
		foreach ( array( 'woocommerce_new_order', 'woocommerce_order_status_changed', 'wpp_order_priority_toggled', 'wpp_priority_order_upgraded' ) as $hook ) {
			add_action( $hook, array( self::class, 'flush_cache' ) );
		}
	}

	/**
	 * Hours a priority order may wait before it is overdue (0 = tracking off).
	 */
	public static function get_hours(): int {
		return max( 0, (int) get_option( 'wpp_sla_hours', '0' ) );
	}

	/**
	 * Seconds an open priority order has been waiting, or null when it is not waiting.
	 */
	public static function get_waiting_seconds( \WC_Order $order, ?int $now = null ): ?int {
		if ( $order->get_meta( '_priority_processing' ) !== 'yes' || ! in_array( $order->get_status(), self::OPEN_STATUSES, true ) ) {
			return null;
		}

		$created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		if ( ! $created ) {
			return null;
		}

		return max( 0, ( $now ?? time() ) - $created->getTimestamp() );
	}

	/**
	 * Whether an open priority order has waited longer than the SLA.
	 */
	public static function is_overdue( \WC_Order $order, ?int $now = null ): bool {
		$hours   = self::get_hours();
		$waiting = self::get_waiting_seconds( $order, $now );

		return $hours > 0 && null !== $waiting && $waiting >= $hours * HOUR_IN_SECONDS;
	}

	/**
	 * "Waiting 5 hours" / "Overdue: waiting 2 days" ('' when the order is not waiting).
	 */
	public static function get_waiting_label( \WC_Order $order, ?int $now = null ): string {
		$waiting = self::get_waiting_seconds( $order, $now );
		if ( null === $waiting ) {
			return '';
		}

		$now      = $now ?? time();
		$duration = function_exists( 'human_time_diff' )
			? human_time_diff( $now - $waiting, $now )
			: sprintf( '%dh', (int) floor( $waiting / HOUR_IN_SECONDS ) );

		return self::is_overdue( $order, $now )
			/* translators: %s: duration such as "5 hours" */
			? sprintf( __( 'Overdue: waiting %s', 'woo-priority' ), $duration )
			/* translators: %s: duration such as "5 hours" */
			: sprintf( __( 'Waiting %s', 'woo-priority' ), $duration );
	}

	/**
	 * wc_get_orders() arguments that select overdue priority orders.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_overdue_query_args( ?int $now = null ): array {
		return array(
			'status'       => array_map( static fn( string $status ): string => 'wc-' . $status, self::OPEN_STATUSES ),
			'meta_key'     => '_priority_processing', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'   => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'date_created' => '<=' . ( ( $now ?? time() ) - self::get_hours() * HOUR_IN_SECONDS ),
		);
	}

	/**
	 * Number of overdue priority orders (cached for a few minutes; 0 when tracking is off).
	 */
	public static function count_overdue(): int {
		if ( self::get_hours() <= 0 ) {
			return 0;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$result = wc_get_orders(
			array_merge(
				self::get_overdue_query_args(),
				array(
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
				)
			)
		);
		$count  = (int) ( $result->total ?? 0 );
		set_transient( self::CACHE_KEY, $count, self::CACHE_TTL );

		return $count;
	}

	/**
	 * Drop the cached overdue count.
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Warn on the orders list, the WordPress dashboard and the settings tab.
	 */
	public function render_admin_notice(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) || ! $this->is_notice_screen() ) {
			return;
		}

		$count = self::count_overdue();
		if ( $count <= 0 ) {
			return;
		}

		$url = add_query_arg(
			Admin_Order_List::FILTER_PARAM,
			Admin_Order_List::FILTER_OVERDUE,
			self::get_orders_url()
		);

		printf(
			'<div class="notice notice-warning wpp-overdue-notice"><p>⏰ %s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: 1: number of orders, 2: number of hours */
					_n(
						'%1$d priority order has been waiting longer than %2$d hours.',
						'%1$d priority orders have been waiting longer than %2$d hours.',
						$count,
						'woo-priority'
					),
					$count,
					self::get_hours()
				)
			),
			esc_url( $url ),
			esc_html__( 'Show them', 'woo-priority' )
		);
	}

	/**
	 * Orders list URL for the active storage (HPOS or posts).
	 */
	public static function get_orders_url(): string {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		return admin_url( $hpos ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order' );
	}

	/**
	 * Screens that show the overdue warning.
	 */
	private function is_notice_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		if ( in_array( $screen->id, array( 'dashboard', 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			// Not on the single order edit screen of the HPOS list page.
			return ! isset( $_GET['action'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return class_exists( 'Admin_WC_Settings_Tab' ) && Admin_WC_Settings_Tab::is_tab_request();
	}
}
