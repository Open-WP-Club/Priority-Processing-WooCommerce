<?php
/**
 * Order list filter and bulk actions
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.9.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Order_List {

	public const FILTER_PARAM   = 'wpp_priority_filter';
	public const FILTER_YES     = 'priority';
	public const FILTER_NO      = 'not_priority';
	public const FILTER_OVERDUE = 'overdue';

	public const COLUMN = 'wpp_priority';

	/** Query flag set on the orders list query when open priority orders go first. */
	public const SORT_FLAG = 'wpp_open_priority_first';

	public const ACTION_MARK   = 'wpp_mark_priority';
	public const ACTION_REMOVE = 'wpp_remove_priority';

	private const META_KEY = '_priority_processing';

	private ?Core_Orders $orders;

	/**
	 * @param Core_Orders|null $orders Orders handler; falls back to the plugin instance.
	 */
	public function __construct( ?Core_Orders $orders = null ) {
		$this->orders = $orders;

		// HPOS orders list.
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', [ $this, 'render_filter' ] );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', [ $this, 'filter_hpos_query_args' ] );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', [ $this, 'register_bulk_actions' ] );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', [ $this, 'handle_bulk_actions' ], 10, 3 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', [ $this, 'add_column' ] );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ $this, 'render_column_hpos' ], 10, 2 );
		add_filter( 'woocommerce_orders_table_query_clauses', [ $this, 'sort_hpos_clauses' ], 10, 3 );

		// Legacy post-based orders list.
		add_action( 'restrict_manage_posts', [ $this, 'render_filter_legacy' ], 10, 1 );
		add_action( 'pre_get_posts', [ $this, 'filter_legacy_query' ] );
		add_filter( 'bulk_actions-edit-shop_order', [ $this, 'register_bulk_actions' ] );
		add_filter( 'handle_bulk_actions-edit-shop_order', [ $this, 'handle_bulk_actions' ], 10, 3 );
		add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_column' ] );
		add_action( 'manage_shop_order_posts_custom_column', [ $this, 'render_column_legacy' ], 10, 2 );
		add_filter( 'posts_clauses', [ $this, 'sort_legacy_clauses' ], 10, 2 );

		add_action( 'admin_notices', [ $this, 'render_bulk_notice' ] );
	}

	/**
	 * Allow-list a raw filter value
	 *
	 * @param mixed $value Raw value.
	 * @return string One of the FILTER_* constants, or '' for no filtering.
	 */
	public static function sanitize_filter( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( $value );
		return in_array( $value, [ self::FILTER_YES, self::FILTER_NO, self::FILTER_OVERDUE ], true ) ? $value : '';
	}

	/**
	 * Currently requested filter, sanitized
	 */
	private function get_requested_filter(): string {
		return self::sanitize_filter( wp_unslash( $_GET[ self::FILTER_PARAM ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a list filter that changes nothing; sanitize_filter() allows only its three values.
	}

	/**
	 * Echo the filter dropdown
	 */
	public function render_filter(): void {
		$current = $this->get_requested_filter();
		$options = [
			''               => __( 'Priority: All', 'woo-priority' ),
			self::FILTER_YES => __( 'Priority only', 'woo-priority' ),
			self::FILTER_NO  => __( 'Not priority', 'woo-priority' ),
		];
		if ( Core_Sla::get_hours() > 0 ) {
			$options[ self::FILTER_OVERDUE ] = __( 'Overdue priority', 'woo-priority' );
		}

		echo '<select name="' . esc_attr( self::FILTER_PARAM ) . '" id="wpp-priority-filter">';
		foreach ( $options as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $value ),
				(string) $value === $current ? ' selected="selected"' : '',
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Filter dropdown for the legacy list (restrict_manage_posts fires for every post type)
	 *
	 * @param string $post_type Current post type.
	 */
	public function render_filter_legacy( string $post_type = '' ): void {
		if ( $post_type !== 'shop_order' ) {
			return;
		}
		$this->render_filter();
	}

	/**
	 * Add the priority clause to a meta_query, keeping whatever is already there
	 *
	 * @param mixed  $meta_query Existing meta_query (any shape).
	 * @param string $filter     Sanitized filter value.
	 */
	public function build_meta_query( mixed $meta_query, string $filter ): array {
		$meta_query = is_array( $meta_query ) ? $meta_query : [];

		if ( $filter === self::FILTER_YES || $filter === self::FILTER_OVERDUE ) {
			$clause = [
				'key'     => self::META_KEY,
				'value'   => 'yes',
				'compare' => '=',
			];
		} elseif ( $filter === self::FILTER_NO ) {
			// Removing priority deletes the meta, but tolerate any non-'yes' value too.
			$clause = [
				'relation' => 'OR',
				[
					'key'     => self::META_KEY,
					'compare' => 'NOT EXISTS',
				],
				[
					'key'     => self::META_KEY,
					'value'   => 'yes',
					'compare' => '!=',
				],
			];
		} else {
			return $meta_query;
		}

		if ( ! $meta_query ) {
			return [ $clause ];
		}

		return [
			'relation' => 'AND',
			$meta_query,
			$clause,
		];
	}

	/**
	 * HPOS: apply the filter to the list table query args
	 *
	 * @param array $args wc_get_orders() style args.
	 */
	public function filter_hpos_query_args( array $args ): array {
		if ( self::should_sort_priority_first() ) {
			$args[ self::SORT_FLAG ] = true;
		}

		$filter = $this->get_requested_filter();
		if ( $filter === '' ) {
			return $args;
		}
		$args['meta_query'] = $this->build_meta_query( $args['meta_query'] ?? [], $filter ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		if ( $filter === self::FILTER_OVERDUE ) {
			$overdue              = Core_Sla::get_overdue_query_args();
			$args['status']       = $overdue['status'];
			$args['date_created'] = $overdue['date_created'];
		}
		return $args;
	}

	/**
	 * Legacy: apply the filter to the main orders query
	 *
	 * @param WP_Query $query Query being prepared.
	 */
	public function filter_legacy_query( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || $query->get( 'post_type' ) !== 'shop_order' ) {
			return;
		}
		if ( self::should_sort_priority_first() ) {
			$query->set( self::SORT_FLAG, true );
		}

		$filter = $this->get_requested_filter();
		if ( $filter === '' ) {
			return;
		}
		$query->set( 'meta_query', $this->build_meta_query( $query->get( 'meta_query' ), $filter ) );
		if ( $filter === self::FILTER_OVERDUE ) {
			$query->set( 'post_status', array_map( static fn( string $status ): string => 'wc-' . $status, Core_Sla::OPEN_STATUSES ) );
			$query->set(
				'date_query',
				[
					[
						'column'    => 'post_date_gmt',
						'before'    => gmdate( 'Y-m-d H:i:s', time() - Core_Sla::get_hours() * HOUR_IN_SECONDS ),
						'inclusive' => true,
					],
				]
			);
		}
	}

	/**
	 * Whether open priority orders should be listed first
	 *
	 * Only with the setting on and when the merchant has not picked a column to sort by.
	 */
	public static function should_sort_priority_first(): bool {
		return get_option( 'wpp_sort_priority_first', '0' ) === '1'
			&& empty( $_GET['orderby'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * SQL that ranks open priority orders above the rest
	 *
	 * @param string $meta_alias   Alias of the joined priority meta row.
	 * @param string $status_column Column holding the order status.
	 */
	public static function get_priority_order_sql( string $meta_alias, string $status_column ): string {
		$statuses = implode(
			', ',
			array_map( static fn( string $status ): string => "'wc-" . esc_sql( $status ) . "'", Core_Sla::OPEN_STATUSES )
		);

		return "( {$meta_alias}.meta_value = 'yes' AND {$status_column} IN ( {$statuses} ) ) DESC";
	}

	/**
	 * HPOS: put open priority orders first on the orders list
	 *
	 * @param array<string, string> $clauses SQL clauses.
	 * @param object                $query   OrdersTableQuery.
	 * @param array<string, mixed>  $args    Query args.
	 * @return array<string, string>
	 */
	public function sort_hpos_clauses( $clauses, $query = null, $args = [] ): array {
		$clauses = (array) $clauses;
		if ( empty( $args[ self::SORT_FLAG ] ) || ! is_object( $query ) || ! method_exists( $query, 'get_table_name' ) || str_contains( (string) ( $clauses['join'] ?? '' ), 'wpp_prio' ) ) {
			return $clauses;
		}

		$orders = $query->get_table_name( 'orders' );
		$meta   = $query->get_table_name( 'meta' );

		$clauses['join']    = ( $clauses['join'] ?? '' ) . " LEFT JOIN {$meta} AS wpp_prio ON ( wpp_prio.order_id = {$orders}.id AND wpp_prio.meta_key = '_priority_processing' )";
		$order_by           = trim( (string) ( $clauses['orderby'] ?? '' ) );
		$clauses['orderby'] = self::get_priority_order_sql( 'wpp_prio', "{$orders}.status" ) . ( $order_by !== '' ? ', ' . $order_by : '' );

		return $clauses;
	}

	/**
	 * Legacy: put open priority orders first on the orders list
	 *
	 * @param array<string, string> $clauses SQL clauses.
	 * @param WP_Query              $query   Query.
	 * @return array<string, string>
	 */
	public function sort_legacy_clauses( $clauses, $query = null ): array {
		$clauses = (array) $clauses;
		if ( ! is_object( $query ) || ! method_exists( $query, 'get' ) || ! $query->get( self::SORT_FLAG ) || str_contains( (string) ( $clauses['join'] ?? '' ), 'wpp_prio' ) ) {
			return $clauses;
		}

		global $wpdb;
		$clauses['join']    = ( $clauses['join'] ?? '' ) . " LEFT JOIN {$wpdb->postmeta} AS wpp_prio ON ( wpp_prio.post_id = {$wpdb->posts}.ID AND wpp_prio.meta_key = '_priority_processing' )";
		$order_by           = trim( (string) ( $clauses['orderby'] ?? '' ) );
		$clauses['orderby'] = self::get_priority_order_sql( 'wpp_prio', "{$wpdb->posts}.post_status" ) . ( $order_by !== '' ? ', ' . $order_by : '' );

		return $clauses;
	}

	/**
	 * Add the "Priority" column after the order number
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : [];
		$result  = [];
		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;
			if ( $key === 'order_number' ) {
				$result[ self::COLUMN ] = __( 'Priority', 'woo-priority' );
			}
		}
		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = __( 'Priority', 'woo-priority' );
		}
		return $result;
	}

	/**
	 * Column content: ⚡ plus how long an open priority order has been waiting
	 */
	public function get_column_html( WC_Order $order ): string {
		if ( $order->get_meta( self::META_KEY ) !== 'yes' ) {
			return '<span aria-hidden="true">–</span>';
		}

		$waiting = Core_Sla::get_waiting_label( $order );
		$class   = Core_Sla::is_overdue( $order ) ? 'wpp-col-overdue' : 'wpp-col-priority';
		$html    = '<span class="' . esc_attr( $class ) . '" title="' . esc_attr__( 'Priority Processing', 'woo-priority' ) . '">⚡';
		if ( $waiting !== '' ) {
			$html .= ' <small>' . esc_html( $waiting ) . '</small>';
		}

		return $html . '</span>';
	}

	/**
	 * HPOS column renderer
	 *
	 * @param string   $column Column id.
	 * @param WC_Order $order  Order.
	 */
	public function render_column_hpos( $column, $order ): void {
		if ( $column === self::COLUMN && $order instanceof WC_Order ) {
			echo $this->get_column_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_column_html().
		}
	}

	/**
	 * Legacy column renderer
	 *
	 * @param string $column  Column id.
	 * @param int    $post_id Order id.
	 */
	public function render_column_legacy( $column, $post_id ): void {
		if ( $column !== self::COLUMN ) {
			return;
		}
		$order = wc_get_order( (int) $post_id );
		if ( $order instanceof WC_Order ) {
			echo $this->get_column_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_column_html().
		}
	}

	/**
	 * Add the bulk actions to the dropdown
	 *
	 * @param array $actions Existing bulk actions.
	 */
	public function register_bulk_actions( $actions ): array {
		$actions                        = is_array( $actions ) ? $actions : [];
		$actions[ self::ACTION_MARK ]   = __( 'Mark as priority', 'woo-priority' );
		$actions[ self::ACTION_REMOVE ] = __( 'Remove priority', 'woo-priority' );
		return $actions;
	}

	/**
	 * Run the bulk actions. WordPress/WooCommerce verify the bulk nonce before this fires.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Selected bulk action.
	 * @param array  $ids         Selected order IDs.
	 * @return string Redirect URL carrying the result counts.
	 */
	public function handle_bulk_actions( $redirect_to, $action, $ids ): string {
		$redirect_to = (string) $redirect_to;
		if ( ! in_array( $action, [ self::ACTION_MARK, self::ACTION_REMOVE ], true ) ) {
			return $redirect_to;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect_to;
		}

		$orders_handler = $this->orders ?? WooCommerce_Priority_Processing::instance()->core_orders ?? null;
		if ( ! $orders_handler ) {
			return $redirect_to;
		}

		$add     = ( $action === self::ACTION_MARK );
		$changed = 0;

		foreach ( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}

			// Skip orders that are already in the requested state.
			$has_priority = $order->get_meta( self::META_KEY ) === 'yes';
			if ( $add === $has_priority ) {
				continue;
			}

			try {
				if ( $orders_handler->apply_priority_change( $order, $add ? 'add' : 'remove', true ) ) {
					++$changed;
				}
			} catch ( Exception $e ) {
				wpp_log( "Bulk priority change failed for order #{$order_id}: " . $e->getMessage() );
			}
		}

		$redirect_to = remove_query_arg( [ 'wpp_bulk_marked', 'wpp_bulk_removed' ], $redirect_to );
		return add_query_arg( $add ? 'wpp_bulk_marked' : 'wpp_bulk_removed', $changed, $redirect_to );
	}

	/**
	 * Build the success notice text for the bulk result in the query string
	 *
	 * @param array $query Query args (normally $_GET).
	 * @return string Empty when there is nothing to report.
	 */
	public function get_notice_message( array $query ): string {
		if ( isset( $query['wpp_bulk_marked'] ) ) {
			$count = absint( $query['wpp_bulk_marked'] );
			if ( $count === 0 ) {
				return __( 'No orders were changed. The selected orders already have priority or cannot be modified.', 'woo-priority' );
			}
			return sprintf(
				/* translators: %d: number of orders */
				_n( '%d order marked as priority.', '%d orders marked as priority.', $count, 'woo-priority' ),
				$count
			);
		}

		if ( isset( $query['wpp_bulk_removed'] ) ) {
			$count = absint( $query['wpp_bulk_removed'] );
			if ( $count === 0 ) {
				return __( 'No orders were changed. The selected orders do not have priority or cannot be modified.', 'woo-priority' );
			}
			return sprintf(
				/* translators: %d: number of orders */
				_n( 'Priority removed from %d order.', 'Priority removed from %d orders.', $count, 'woo-priority' ),
				$count
			);
		}

		return '';
	}

	/**
	 * Show the bulk result notice on the orders list
	 */
	public function render_bulk_notice(): void {
		if ( ! $this->is_orders_page() ) {
			return;
		}
		$message = $this->get_notice_message( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $message === '' ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Check if current screen is an orders list page
	 */
	private function is_orders_page(): bool {
		global $pagenow, $typenow;

		if ( $pagenow === 'edit.php' && $typenow === 'shop_order' ) {
			return true;
		}
		return isset( $_GET['page'] ) && $_GET['page'] === 'wc-orders' && ! isset( $_GET['action'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
