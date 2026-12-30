<?php
/**
 * Reports and exports
 *
 * WooCommerce Analytics > Orders gets a "Priority" filter (all / priority only /
 * not priority) that also applies to the charts, and a "Priority" column that is
 * included in the report's CSV download. Order export plugins get a Priority
 * field too (Advanced Order Export For WooCommerce).
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.10.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Reports {

	/** Query parameter of the Analytics filter. */
	public const PARAM = 'wpp_priority';

	public const FILTER_ALL = 'all';
	public const FILTER_YES = 'priority';
	public const FILTER_NO  = 'not_priority';

	/** Key added to each Analytics orders row and export item. */
	public const FIELD = 'wpp_priority';

	private const META_KEY   = '_priority_processing';
	private const JOIN_ALIAS = 'wpp_report_prio';

	/** Filter of the Analytics query being built (set by the query args filters). */
	private static string $current_filter = self::FILTER_ALL;

	public function __construct() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_analytics_script' ] );

		// Filter: remember the value for the clause filters and make it part of the cache key.
		add_filter( 'woocommerce_analytics_orders_query_args', [ $this, 'add_query_arg' ] );
		add_filter( 'woocommerce_analytics_orders_stats_query_args', [ $this, 'add_query_arg' ] );
		foreach ( [ 'orders_subquery', 'orders_stats_total', 'orders_stats_interval' ] as $context ) {
			add_filter( "woocommerce_analytics_clauses_join_{$context}", [ $this, 'add_join_clause' ] );
			add_filter( "woocommerce_analytics_clauses_where_{$context}", [ $this, 'add_where_clause' ] );
		}

		// Column: flag on each row, then in the CSV export.
		add_filter( 'woocommerce_rest_prepare_report_orders', [ $this, 'add_priority_to_report_item' ], 10, 2 );
		add_filter( 'woocommerce_report_orders_export_columns', [ $this, 'add_export_column' ] );
		add_filter( 'woocommerce_report_orders_prepare_export_item', [ $this, 'add_export_value' ], 10, 2 );

		// Advanced Order Export For WooCommerce.
		add_filter( 'woe_get_order_fields', [ $this, 'add_woe_field' ] );
		add_filter( 'woe_get_order_value_' . self::FIELD, [ $this, 'get_woe_value' ], 10, 3 );
	}

	/**
	 * Normalise a filter value: anything unknown means "all".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_filter( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return in_array( $value, [ self::FILTER_YES, self::FILTER_NO ], true ) ? $value : self::FILTER_ALL;
	}

	/**
	 * Filter value of the current request (Analytics passes it in the query string).
	 */
	public static function get_request_filter(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only report filter.
		return self::sanitize_filter( isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : '' );
	}

	/**
	 * @param array<string, mixed> $args Report query args.
	 * @return array<string, mixed>
	 */
	public function add_query_arg( $args ): array {
		$args                 = (array) $args;
		$args[ self::PARAM ]  = self::sanitize_filter( $args[ self::PARAM ] ?? self::get_request_filter() );
		self::$current_filter = $args[ self::PARAM ];

		return $args;
	}

	/**
	 * @param string[] $clauses JOIN clauses.
	 * @return string[]
	 */
	public function add_join_clause( $clauses ): array {
		$clauses = (array) $clauses;
		$filter  = self::$current_filter !== self::FILTER_ALL ? self::$current_filter : self::get_request_filter();
		if ( $filter === self::FILTER_ALL || str_contains( implode( ' ', $clauses ), self::JOIN_ALIAS ) ) {
			return $clauses;
		}

		$clauses[] = self::get_join_sql( self::uses_hpos() );

		return $clauses;
	}

	/**
	 * @param string[] $clauses WHERE clauses.
	 * @return string[]
	 */
	public function add_where_clause( $clauses ): array {
		$clauses = (array) $clauses;
		$filter  = self::$current_filter !== self::FILTER_ALL ? self::$current_filter : self::get_request_filter();
		$sql     = self::get_where_sql( $filter );
		if ( $sql !== '' ) {
			$clauses[] = $sql;
		}

		return $clauses;
	}

	/**
	 * LEFT JOIN of the priority meta onto wc_order_stats.
	 */
	public static function get_join_sql( bool $hpos ): string {
		global $wpdb;
		$stats = $wpdb->prefix . 'wc_order_stats';
		$alias = self::JOIN_ALIAS;

		if ( $hpos ) {
			$meta = $wpdb->prefix . 'wc_orders_meta';

			return "LEFT JOIN {$meta} AS {$alias} ON ( {$alias}.order_id = {$stats}.order_id AND {$alias}.meta_key = '" . self::META_KEY . "' )";
		}

		return "LEFT JOIN {$wpdb->postmeta} AS {$alias} ON ( {$alias}.post_id = {$stats}.order_id AND {$alias}.meta_key = '" . self::META_KEY . "' )";
	}

	/**
	 * WHERE condition for a filter value ('' for "all").
	 */
	public static function get_where_sql( string $filter ): string {
		$alias = self::JOIN_ALIAS;

		return match ( $filter ) {
			self::FILTER_YES => "AND {$alias}.meta_value = 'yes'",
			self::FILTER_NO  => "AND ( {$alias}.meta_value IS NULL OR {$alias}.meta_value <> 'yes' )",
			default          => '',
		};
	}

	private static function uses_hpos(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Whether an order id is a priority order.
	 */
	public static function is_priority_order_id( int $order_id ): bool {
		$order = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;

		return $order instanceof \WC_Order && $order->get_meta( self::META_KEY ) === 'yes';
	}

	/**
	 * @param \WP_REST_Response    $response Report row response.
	 * @param array<string, mixed> $report   Report row.
	 * @return \WP_REST_Response
	 */
	public function add_priority_to_report_item( $response, $report = [] ) {
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) ) {
			return $response;
		}

		$data                = (array) $response->get_data();
		$order_id            = (int) ( $data['order_id'] ?? ( is_array( $report ) ? ( $report['order_id'] ?? 0 ) : 0 ) );
		$data[ self::FIELD ] = self::is_priority_order_id( $order_id );
		$response->set_data( $data );

		return $response;
	}

	/**
	 * @param array<string, string> $columns Export columns.
	 * @return array<string, string>
	 */
	public function add_export_column( $columns ): array {
		$columns                = (array) $columns;
		$columns[ self::FIELD ] = __( 'Priority', 'woo-priority' );

		return $columns;
	}

	/**
	 * @param array<string, mixed> $export_item Export row.
	 * @param array<string, mixed> $item        Report row.
	 * @return array<string, mixed>
	 */
	public function add_export_value( $export_item, $item = [] ): array {
		$export_item = (array) $export_item;
		$item        = (array) $item;
		$priority    = array_key_exists( self::FIELD, $item )
			? (bool) $item[ self::FIELD ]
			: self::is_priority_order_id( (int) ( $item['order_id'] ?? 0 ) );

		$export_item[ self::FIELD ] = self::get_yes_no( $priority );

		return $export_item;
	}

	public static function get_yes_no( bool $priority ): string {
		return $priority ? __( 'Yes', 'woo-priority' ) : __( 'No', 'woo-priority' );
	}

	/**
	 * Advanced Order Export For WooCommerce: offer a "Priority" order field.
	 *
	 * @param array<string, array<string, mixed>> $fields Order fields.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_woe_field( $fields ): array {
		$fields                = (array) $fields;
		$fields[ self::FIELD ] = [
			'label'   => __( 'Priority', 'woo-priority' ),
			'colname' => __( 'Priority', 'woo-priority' ),
			'checked' => 1,
		];

		return $fields;
	}

	/**
	 * @param mixed     $value     Current value.
	 * @param \WC_Order $order     Order.
	 * @param string    $fieldname Field name.
	 */
	public function get_woe_value( $value, $order = null, $fieldname = '' ): string {
		return self::get_yes_no( $order instanceof \WC_Order && $order->get_meta( self::META_KEY ) === 'yes' );
	}

	/**
	 * Load the Analytics filter and column on WooCommerce Admin pages.
	 */
	public function enqueue_analytics_script( string $hook = '' ): void {
		if ( ! self::is_analytics_page( $hook ) ) {
			return;
		}

		wp_enqueue_script(
			'wpp-analytics',
			WPP_PLUGIN_URL . 'assets/js/analytics.js',
			[ 'wp-hooks' ],
			WPP_VERSION,
			true
		);

		wp_localize_script(
			'wpp-analytics',
			'wppAnalytics',
			[
				'param'  => self::PARAM,
				'field'  => self::FIELD,
				'labels' => [
					'filter'      => __( 'Priority', 'woo-priority' ),
					'all'         => __( 'All orders', 'woo-priority' ),
					'priority'    => __( 'Priority only', 'woo-priority' ),
					'notPriority' => __( 'Not priority', 'woo-priority' ),
					'column'      => __( 'Priority', 'woo-priority' ),
					'yes'         => __( 'Yes', 'woo-priority' ),
					'no'          => __( 'No', 'woo-priority' ),
				],
			]
		);
	}

	private static function is_analytics_page( string $hook ): bool {
		if ( class_exists( '\Automattic\WooCommerce\Admin\PageController' ) ) {
			return \Automattic\WooCommerce\Admin\PageController::is_admin_page();
		}

		return $hook === 'woocommerce_page_wc-admin';
	}
}
