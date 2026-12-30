<?php
/**
 * Core Statistics Handler
 * Manages statistics calculation, caching, and display for priority orders
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.0.0
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core Statistics Class
 *
 * @since 1.0.0
 */
class Core_Statistics {

	private readonly string $cache_key;

	public function __construct() {
		$this->cache_key = 'wpp_statistics_data';
		add_action( 'wp_ajax_wpp_refresh_stats', [ $this, 'ajax_refresh_stats' ] );
		add_action( 'wpp_daily_stats_refresh', [ $this, 'daily_cache_refresh' ] );
	}

	/**
	 * Get statistics data with caching
	 *
	 * @param bool $force_refresh Skip cache and recalculate.
	 * @return array<string, mixed>
	 */
	public function get_statistics( bool $force_refresh = false ): array {
		if ( ! $force_refresh ) {
			$cached = get_transient( $this->cache_key );
			if ( $cached !== false ) {
				wpp_log( 'Statistics loaded from cache' );
				return $cached;
			}
		}

		wpp_log( 'Calculating fresh statistics...' );
		$stats = $this->calculate_statistics();
		set_transient( $this->cache_key, $stats, DAY_IN_SECONDS );
		wpp_log( 'Statistics cached for 24 hours' );

		return $stats;
	}

	/**
	 * Count orders matching given args using a lightweight COUNT query.
	 * Uses wc_get_orders() with paginate:true so WC runs a COUNT(*) instead of
	 * fetching IDs — safe with both HPOS and legacy storage.
	 *
	 * @param array<string, mixed> $args
	 * @return int
	 */
	private function count_orders( array $args ): int {
		$result = wc_get_orders(
			array_merge(
				$args,
				[
					'paginate' => true,
					'limit'    => 1,
				]
			)
		);

		return (int) ( $result->total ?? 0 );
	}

	/**
	 * Calculate all statistics in one pass using efficient COUNT queries.
	 *
	 * @return array<string, mixed>
	 */
	private function calculate_statistics(): array {
		$stats = [
			'total_priority_orders'      => 0,
			'total_priority_revenue'     => 0.0,
			'today_priority_orders'      => 0,
			'this_week_priority_orders'  => 0,
			'this_month_priority_orders' => 0,
			'priority_percentage'        => 0.0,
			'average_priority_fee'       => 0.0,
			'total_orders'               => 0,
			'month_priority_revenue'     => 0.0,
			'priority_rate_30d'          => 0.0,
			'avg_priority_hours'         => null,
			'avg_standard_hours'         => null,
			'last_updated'               => current_time( 'mysql' ),
		];

		$all_statuses = array_keys( wc_get_order_statuses() );

		$priority_base = [
			'meta_key'   => '_priority_processing',
			'meta_value' => 'yes',
			'status'     => $all_statuses,
		];

		$stats['total_priority_orders'] = $this->count_orders( $priority_base );

		// Period boundaries are store-local midnights, passed as UTC timestamps
		// (WC treats bare dates as site-local, but gmdate() produced UTC dates,
		// shifting "today" by the store's offset).
		$today = new DateTimeImmutable( 'today', wp_timezone() );

		$stats['today_priority_orders'] = $this->count_orders(
			array_merge(
				$priority_base,
				[
					'date_created' => '>=' . $today->getTimestamp(),
				]
			)
		);

		$stats['this_week_priority_orders'] = $this->count_orders(
			array_merge(
				$priority_base,
				[
					'date_created' => '>=' . $today->modify( 'monday this week' )->getTimestamp(),
				]
			)
		);

		$stats['this_month_priority_orders'] = $this->count_orders(
			array_merge(
				$priority_base,
				[
					'date_created' => '>=' . $today->modify( 'first day of this month' )->getTimestamp(),
				]
			)
		);

		$stats['total_orders'] = $this->count_orders( [ 'status' => $all_statuses ] );

		$stats = $this->calculate_priority_revenue( $stats );
		$stats = $this->calculate_performance_stats( $stats, $today );

		wpp_log( 'Statistics calculation completed - Total Priority Orders: ' . $stats['total_priority_orders'] );

		return $stats;
	}

	/**
	 * Calculate revenue from priority fees in batches of 100 to limit memory usage.
	 *
	 * @param array<string, mixed> $stats Partial stats array.
	 * @return array<string, mixed>
	 */
	private function calculate_priority_revenue( array $stats ): array {
		$fee_label        = get_option( 'wpp_fee_label', 'Priority Processing & Express Shipping' );
		$priority_revenue = 0.0;
		$total_fee_amount = 0.0;
		$fee_count        = 0;

		if ( $stats['total_priority_orders'] === 0 ) {
			return $this->apply_derived_stats( $stats, 0.0, 0 );
		}

		try {
			$base = [
				'meta_key'   => '_priority_processing',
				'meta_value' => 'yes',
				'status'     => [ 'completed', 'processing', 'on-hold', 'pending' ],
				'limit'      => 100,
				'paginate'   => true,
			];

			$page = 1;
			do {
				$result = wc_get_orders( array_merge( $base, [ 'paged' => $page ] ) );

				foreach ( $result->orders as $order ) {
					$stored_fee_amount = $order->get_meta( '_priority_fee_amount' );
					if ( '' !== $stored_fee_amount && is_numeric( $stored_fee_amount ) ) {
						$amount = (float) $stored_fee_amount;
						if ( $amount > 0 ) {
							$priority_revenue += $amount;
							$total_fee_amount += $amount;
							++$fee_count;
						}
						continue;
					}

					foreach ( $order->get_fees() as $fee ) {
						if ( Frontend_Fees::is_priority_fee( $fee, (string) $fee_label ) ) {
							$amount            = floatval( $fee->get_total() );
							$priority_revenue += $amount;
							$total_fee_amount += $amount;
							++$fee_count;
						}
					}
				}

				++$page;
			} while ( $page <= $result->max_num_pages );

			wpp_log( 'Revenue calculation complete (' . $result->total . ' orders, ' . $fee_count . ' fees)' );

		} catch ( Exception $e ) {
			wpp_log( 'Error calculating priority revenue: ' . $e->getMessage() );
		}

		$stats['total_priority_revenue'] = $priority_revenue;

		return $this->apply_derived_stats( $stats, $total_fee_amount, $fee_count );
	}

	/**
	 * Orders sampled per group when averaging completion times.
	 */
	private const COMPLETION_SAMPLE = 500;

	/**
	 * Fee revenue this month, priority rate over 30 days and average time to completion
	 *
	 * @param array<string, mixed> $stats Stats so far.
	 * @param DateTimeImmutable    $today Store-local midnight today.
	 * @return array<string, mixed>
	 */
	private function calculate_performance_stats( array $stats, DateTimeImmutable $today ): array {
		try {
			$since_30d    = $today->modify( '-30 days' )->getTimestamp();
			$all_statuses = array_keys( wc_get_order_statuses() );

			$recent_all                 = $this->count_orders(
				[
					'status'       => $all_statuses,
					'date_created' => '>=' . $since_30d,
				]
			);
			$recent_priority            = $this->count_orders(
				[
					'status'       => $all_statuses,
					'meta_key'     => '_priority_processing',
					'meta_value'   => 'yes',
					'date_created' => '>=' . $since_30d,
				]
			);
			$stats['priority_rate_30d'] = $recent_all > 0 ? round( $recent_priority / $recent_all * 100, 1 ) : 0.0;

			$stats['month_priority_revenue'] = $this->sum_priority_fees(
				[
					'meta_key'     => '_priority_processing',
					'meta_value'   => 'yes',
					'status'       => [ 'completed', 'processing', 'on-hold', 'pending' ],
					'date_created' => '>=' . $today->modify( 'first day of this month' )->getTimestamp(),
				]
			);

			$completed                   = [
				'status'         => [ 'completed' ],
				'date_completed' => '>=' . $since_30d,
				'limit'          => self::COMPLETION_SAMPLE,
				'orderby'        => 'date',
				'order'          => 'DESC',
			];
			$stats['avg_priority_hours'] = self::average_completion_hours(
				wc_get_orders(
					array_merge(
						$completed,
						[
							'meta_key'   => '_priority_processing',
							'meta_value' => 'yes',
						]
					)
				)
			);
			$stats['avg_standard_hours'] = self::average_completion_hours(
				wc_get_orders(
					array_merge(
						$completed,
						[
							'meta_query' => [
								[
									'key'     => '_priority_processing',
									'compare' => 'NOT EXISTS',
								],
							],
						]
					)
				)
			);
		} catch ( Exception $e ) {
			wpp_log( 'Error calculating performance statistics: ' . $e->getMessage() );
		}

		return $stats;
	}

	/**
	 * Sum the priority fees of all orders matching the query (batches of 100)
	 *
	 * @param array<string, mixed> $args wc_get_orders() arguments.
	 */
	private function sum_priority_fees( array $args ): float {
		$fee_label = (string) get_option( 'wpp_fee_label', 'Priority Processing & Express Shipping' );
		$total     = 0.0;
		$page      = 1;

		do {
			$result = wc_get_orders(
				array_merge(
					$args,
					[
						'limit'    => 100,
						'paginate' => true,
						'paged'    => $page,
					]
				)
			);
			foreach ( $result->orders as $order ) {
				$stored = $order->get_meta( '_priority_fee_amount' );
				if ( '' !== $stored && is_numeric( $stored ) ) {
					$total += max( 0.0, (float) $stored );
					continue;
				}
				foreach ( $order->get_fees() as $fee ) {
					if ( Frontend_Fees::is_priority_fee( $fee, $fee_label ) ) {
						$total += (float) $fee->get_total();
					}
				}
			}
			++$page;
		} while ( $page <= (int) $result->max_num_pages );

		return round( $total, 2 );
	}

	/**
	 * Average hours from order creation to completion, or null without data
	 *
	 * @param mixed $orders Orders (wc_get_orders() result).
	 */
	public static function average_completion_hours( $orders ): ?float {
		$hours = [];
		foreach ( is_array( $orders ) ? $orders : [] as $order ) {
			$created   = $order->get_date_created();
			$completed = $order->get_date_completed();
			if ( $created && $completed && $completed->getTimestamp() >= $created->getTimestamp() ) {
				$hours[] = ( $completed->getTimestamp() - $created->getTimestamp() ) / HOUR_IN_SECONDS;
			}
		}

		return $hours ? round( array_sum( $hours ) / count( $hours ), 1 ) : null;
	}

	/**
	 * "5.5 h" / "2.1 days" / "–"
	 */
	public static function format_hours( $hours ): string {
		if ( null === $hours || ! is_numeric( $hours ) ) {
			return '–';
		}
		$hours = (float) $hours;

		return $hours >= 48
			/* translators: %s: number of days */
			? sprintf( __( '%s days', 'woo-priority' ), number_format_i18n( $hours / 24, 1 ) )
			/* translators: %s: number of hours */
			: sprintf( __( '%s h', 'woo-priority' ), number_format_i18n( $hours, 1 ) );
	}

	/**
	 * Calculate percentage and average fee from raw totals.
	 *
	 * @param array<string, mixed> $stats
	 * @param float                $total_fee_amount
	 * @param int                  $fee_count
	 * @return array<string, mixed>
	 */
	private function apply_derived_stats( array $stats, float $total_fee_amount, int $fee_count ): array {
		if ( $stats['total_orders'] > 0 ) {
			$stats['priority_percentage'] = round(
				( $stats['total_priority_orders'] / $stats['total_orders'] ) * 100,
				1
			);
		}

		if ( $fee_count > 0 ) {
			$stats['average_priority_fee'] = round( $total_fee_amount / $fee_count, 2 );
		}

		return $stats;
	}

	/**
	 * Clear statistics cache
	 */
	public function clear_cache(): void {
		delete_transient( $this->cache_key );
		wpp_log( 'Statistics cache cleared' );
	}

	/**
	 * Get formatted statistics for display
	 *
	 * @param array<string, mixed>|null $stats Raw stats (fetched if null).
	 * @return array<string, string>
	 */
	public function get_formatted_statistics( ?array $stats = null ): array {
		if ( $stats === null ) {
			$stats = $this->get_statistics();
		}

		return [
			'total_priority_orders'      => number_format( $stats['total_priority_orders'] ),
			'total_priority_revenue'     => wc_price( $stats['total_priority_revenue'] ),
			'today_priority_orders'      => number_format( $stats['today_priority_orders'] ),
			'this_week_priority_orders'  => number_format( $stats['this_week_priority_orders'] ),
			'this_month_priority_orders' => number_format( $stats['this_month_priority_orders'] ),
			'priority_percentage'        => $stats['priority_percentage'] . '%',
			'average_priority_fee'       => wc_price( $stats['average_priority_fee'] ),
			'month_priority_revenue'     => wc_price( $stats['month_priority_revenue'] ?? 0 ),
			'priority_rate_30d'          => ( $stats['priority_rate_30d'] ?? 0 ) . '%',
			'avg_priority_hours'         => self::format_hours( $stats['avg_priority_hours'] ?? null ),
			'avg_standard_hours'         => self::format_hours( $stats['avg_standard_hours'] ?? null ),
			'overdue_orders'             => number_format( Core_Sla::count_overdue() ),
			'last_updated'               => gmdate( 'Y-m-d H:i:s', strtotime( $stats['last_updated'] ) ),
		];
	}

	/**
	 * AJAX handler for refreshing statistics
	 */
	public function ajax_refresh_stats(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'wpp_admin_nonce' ) ) {
			wp_send_json_error( 'Invalid nonce' );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( 'Insufficient permissions' );
		}

		try {
			$stats     = $this->get_statistics( true );
			$formatted = $this->get_formatted_statistics( $stats );

			$formatted['last_updated'] = wp_date( 'H:i' );

			wpp_log( 'Statistics refreshed via AJAX' );

			wp_send_json_success(
				[
					'stats'     => $stats,
					'formatted' => $formatted,
					'message'   => __( 'Statistics updated successfully', 'woo-priority' ),
				]
			);
		} catch ( Exception $e ) {
			wpp_log( 'Error refreshing statistics: ' . $e->getMessage() );
			wp_send_json_error( 'Error refreshing statistics: ' . $e->getMessage() );
		}
	}

	/**
	 * Get cache info for admin display
	 *
	 * @return array<string, mixed>
	 */
	public function get_cache_info(): array {
		return [
			'is_cached'            => get_transient( $this->cache_key ) !== false,
			'cache_duration_hours' => DAY_IN_SECONDS / HOUR_IN_SECONDS,
			'cache_key'            => $this->cache_key,
		];
	}

	/**
	 * Schedule daily cache refresh
	 */
	public function schedule_daily_refresh(): void {
		if ( ! wp_next_scheduled( 'wpp_daily_stats_refresh' ) ) {
			wp_schedule_event( time(), 'daily', 'wpp_daily_stats_refresh' );
		}
	}

	/** @internal */
	public function daily_cache_refresh(): void {
		wpp_log( 'Running daily statistics cache refresh' );
		$this->get_statistics( true );
	}

	/**
	 * Clean up scheduled events on deactivation
	 */
	public function cleanup_scheduled_events(): void {
		wp_clear_scheduled_hook( 'wpp_daily_stats_refresh' );
	}
}
