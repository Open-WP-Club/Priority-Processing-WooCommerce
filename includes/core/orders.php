<?php
/**
 * Core Orders Handler
 * Manages order display, admin functionality, and priority order handling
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
 * Core Orders Class
 *
 * @since 1.0.0
 */
class Core_Orders {

	public function __construct() {
		add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'display_priority_in_admin' ] );
		add_action( 'admin_head', [ $this, 'orders_list_styles' ] );
		add_action( 'manage_shop_order_posts_custom_column', [ $this, 'modify_order_number_display' ], 10, 2 );
		add_action( 'woocommerce_shop_order_list_table_custom_column', [ $this, 'modify_order_number_display_hpos' ], 10, 2 );

		add_action( 'add_meta_boxes', [ $this, 'add_order_meta_box' ] );
		add_action( 'wp_ajax_wpp_toggle_order_priority', [ $this, 'ajax_toggle_order_priority' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'order_admin_scripts' ] );

		add_action( 'woocommerce_thankyou', [ $this, 'display_priority_on_thank_you' ], 10, 1 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', [ $this, 'display_priority_in_shipping_section' ], 10, 1 );
	}

	/**
	 * Display priority badge in individual order billing section
	 *
	 * @param WC_Order $order
	 */
	public function display_priority_in_admin( WC_Order $order ): void {
		if ( $order->get_meta( '_priority_processing' ) !== 'yes' ) {
			return;
		}
		?>
		<p style="margin-top: 10px;">
			<strong style="color: #d63638;">⚡ <?php esc_html_e( 'Priority Processing', 'woo-priority' ); ?></strong><br>
			<?php esc_html_e( 'This order has priority processing and express shipping', 'woo-priority' ); ?>
		</p>
		<?php
	}

	/**
	 * Inline styles + JS for the orders list page
	 */
	public function orders_list_styles(): void {
		if ( ! $this->is_orders_page() ) {
			return;
		}
		?>
		<style>
			.wpp-priority-flash { color: #d63638; margin-right: 4px; animation: flash 2s infinite; }
			.wpp-priority-order-number { color: #d63638 !important; font-weight: bold !important; }
			.column-wpp_priority { width: 11ch; }
			.wpp-col-priority small { color: #646970; display: block; }
			.wpp-col-overdue, .wpp-col-overdue small { color: #d63638; font-weight: 600; display: block; }
			@keyframes flash { 0%, 50% { opacity: 1; } 25%, 75% { opacity: 0.3; } }
		</style>
		<script>
		jQuery(document).ready(function($) {
			$('.wpp-priority-marker').each(function() {
				var $marker = $(this);
				var $orderCell = $marker.closest('tr').find('.order_number');
				// Only the order link: the cell also holds the "Preview" link, which got a second bolt.
				var $target = $orderCell.find('a.order-view').first();
				if (!$target.length) {
					$target = $orderCell.find('a:not(.order-preview)').first();
				}
				if (!$target.length) {
					$target = $orderCell.find('strong').first();
				}
				$target.addClass('wpp-priority-order-number').prepend('<span class="wpp-priority-flash">⚡</span>');
				$marker.remove();
			});
		});
		</script>
		<?php
	}

	/**
	 * Priority marker for traditional post-based orders list
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function modify_order_number_display( string $column, int $post_id ): void {
		if ( $column !== 'order_number' ) {
			return;
		}
		// Read postmeta directly (primed in bulk by the list table) instead of
		// instantiating a full WC_Order just to check one flag.
		if ( get_post_meta( $post_id, '_priority_processing', true ) === 'yes' ) {
			echo '<span class="wpp-priority-marker" data-order="' . esc_attr( (string) $post_id ) . '" style="display:none;"></span>';
		}
	}

	/**
	 * Priority marker for HPOS orders list
	 *
	 * @param string    $column Column name.
	 * @param WC_Order  $order  Order object.
	 */
	public function modify_order_number_display_hpos( string $column, WC_Order $order ): void {
		if ( $column !== 'order_number' ) {
			return;
		}
		if ( $order->get_meta( '_priority_processing' ) === 'yes' ) {
			echo '<span class="wpp-priority-marker" data-order="' . esc_attr( $order->get_order_number() ) . '" style="display:none;"></span>';
		}
	}

	/**
	 * Check if current screen is an orders list page
	 */
	private function is_orders_page(): bool {
		global $pagenow, $typenow;

		if ( $pagenow === 'edit.php' && $typenow === 'shop_order' ) {
			return true;
		}
		if ( isset( $_GET['page'] ) && $_GET['page'] === 'wc-orders' ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		return false;
	}

	/**
	 * Register priority meta box on order edit pages
	 */
	public function add_order_meta_box(): void {
		add_meta_box(
			'wpp_order_priority',
			__( '⚡ Priority Processing', 'woo-priority' ),
			[ $this, 'order_priority_meta_box' ],
			'shop_order',
			'side',
			'high'
		);

		if ( class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) ) {
			add_meta_box(
				'wpp_order_priority',
				__( '⚡ Priority Processing', 'woo-priority' ),
				[ $this, 'order_priority_meta_box' ],
				wc_get_page_screen_id( 'shop-order' ),
				'side',
				'high'
			);
		}
	}

	/**
	 * Render priority meta box
	 *
	 * @param WP_Post|WC_Order $post_or_order
	 */
	public function order_priority_meta_box( $post_or_order ): void {
		$order = ( $post_or_order instanceof WP_Post ) ? wc_get_order( $post_or_order->ID ) : $post_or_order;

		if ( ! $order ) {
			return;
		}

		wp_nonce_field( 'wpp_order_priority_nonce', 'wpp_order_priority_nonce' );

		echo '<div id="wpp-order-priority-container">';
		echo $this->get_priority_meta_box_inner_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	/**
	 * Build the inner HTML for the priority meta box.
	 * Called both on page render and in AJAX response so the DOM can be
	 * updated without a full page reload.
	 *
	 * @param WC_Order $order
	 * @return string
	 */
	private function get_priority_meta_box_inner_html( WC_Order $order ): string {
		$order_id     = $order->get_id();
		$has_priority = $order->get_meta( '_priority_processing' ) === 'yes';
		$fee_amount   = Core_Fee::get_order_amount( $order );
		$fee_label    = get_option( 'wpp_fee_label', 'Priority Processing & Express Shipping' );
		$dispatch     = Core_Schedule::get_order_dispatch_label( $order );
		$waiting      = Core_Sla::get_waiting_label( $order );
		$upgrade_id   = (int) $order->get_meta( Frontend_Upgrade::PARENT_META );
		$will_refund  = $has_priority && self::refund_applies( $order );

		$existing_fee = null;
		foreach ( $order->get_fees() as $fee ) {
			if ( Frontend_Fees::is_priority_fee( $fee, (string) $fee_label ) ) {
				$existing_fee = $fee;
				break;
			}
		}

		$can_modify = ! in_array( $order->get_status(), [ 'completed', 'refunded', 'cancelled' ], true );

		ob_start();
		if ( $has_priority ) : ?>
			<div class="wpp-priority-active">
				<p><strong style="color: #0f5132;">✅ <?php esc_html_e( 'Priority Processing Active', 'woo-priority' ); ?></strong></p>
				<?php if ( $existing_fee ) : ?>
					<p><?php
						/* translators: %s: formatted fee price */
						printf( esc_html__( 'Fee: %s', 'woo-priority' ), wc_price( $existing_fee->get_total() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?></p>
				<?php endif; ?>
				<?php if ( $upgrade_id > 0 ) : ?>
					<p><?php
						/* translators: %s: order number */
						printf( esc_html__( 'Added after purchase, paid with order #%s', 'woo-priority' ), esc_html( (string) $upgrade_id ) );
					?></p>
				<?php endif; ?>
				<?php if ( $dispatch !== '' ) : ?>
					<p><?php
						/* translators: %s: "today", "tomorrow" or a date */
						printf( esc_html__( 'Dispatch by: %s', 'woo-priority' ), esc_html( $dispatch ) );
					?></p>
				<?php endif; ?>
				<?php if ( $waiting !== '' ) : ?>
					<p class="<?php echo Core_Sla::is_overdue( $order ) ? 'wpp-overdue' : 'wpp-waiting'; ?>"><?php echo esc_html( $waiting ); ?></p>
				<?php endif; ?>
				<?php if ( $can_modify ) : ?>
					<button type="button" id="wpp-remove-priority" class="button button-secondary"
						data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
						style="width: 100%; margin-top: 10px;">
						<?php esc_html_e( 'Remove Priority Processing', 'woo-priority' ); ?>
					</button>
					<?php if ( $will_refund ) : ?>
						<p style="font-size: 12px; color: #666; margin-top: 8px;"><?php esc_html_e( 'The priority fee will be refunded to the customer.', 'woo-priority' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<div class="wpp-priority-inactive">
				<p><strong><?php esc_html_e( 'Standard Processing', 'woo-priority' ); ?></strong></p>
				<?php if ( $can_modify ) : ?>
					<button type="button" id="wpp-add-priority" class="button button-primary"
						data-order-id="<?php echo esc_attr( (string) $order_id ); ?>"
						style="width: 100%; margin-top: 10px;">
						<?php
							/* translators: %s: formatted fee price */
							printf( esc_html__( 'Add Priority Processing (+%s)', 'woo-priority' ), wc_price( $fee_amount ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</button>
					<p style="font-size: 12px; color: #666; margin-top: 8px;">
						<?php
							/* translators: %s: formatted new total */
							printf( esc_html__( 'New total: %s', 'woo-priority' ), wc_price( $order->get_total() + floatval( $fee_amount ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</p>
				<?php else : ?>
					<p style="font-size: 12px; color: #666;">
						<?php esc_html_e( 'Cannot modify completed/cancelled orders', 'woo-priority' ); ?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<div id="wpp-loading" style="display: none; text-align: center; padding: 10px;">
			<span class="spinner is-active" style="float: none;"></span>
			<div style="margin-top: 5px; font-size: 12px;"><?php esc_html_e( 'Processing...', 'woo-priority' ); ?></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX: toggle priority processing on an order
	 */
	public function ajax_toggle_order_priority(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied', 'woo-priority' ) );
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'wpp_order_priority_nonce' ) ) {
			wp_send_json_error( __( 'Invalid nonce', 'woo-priority' ) );
		}

		$order_id = intval( $_POST['order_id'] ?? 0 );
		$action   = sanitize_text_field( wp_unslash( $_POST['priority_action'] ?? '' ) );

		if ( ! $order_id || ! in_array( $action, [ 'add', 'remove' ], true ) ) {
			wp_send_json_error( __( 'Invalid parameters', 'woo-priority' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( __( 'Order not found', 'woo-priority' ) );
		}

		if ( in_array( $order->get_status(), [ 'completed', 'refunded', 'cancelled' ], true ) ) {
			wp_send_json_error( __( 'Cannot modify this order status', 'woo-priority' ) );
		}

		try {
			$fee_label = get_option( 'wpp_fee_label', 'Priority Processing & Express Shipping' );

			if ( $action === 'add' ) {
				if ( $order->get_meta( '_priority_processing' ) === 'yes' ) {
					wp_send_json_error( __( 'Order already has priority processing', 'woo-priority' ) );
				}

				if ( $this->find_priority_fee( $order, (string) $fee_label ) ) {
					wp_send_json_error( __( 'Order already has a priority processing fee', 'woo-priority' ) );
				}

				$message = __( 'Priority processing added successfully!', 'woo-priority' );
			} else {
				$message = __( 'Priority processing removed successfully!', 'woo-priority' );
			}

			$this->apply_priority_change( $order, $action );

			wp_send_json_success(
				[
					'message'       => $message,
					'order_id'      => $order_id,
					'action'        => $action,
					'new_total'     => $order->get_formatted_order_total(),
					'has_priority'  => ( $action === 'add' ),
					'meta_box_html' => $this->get_priority_meta_box_inner_html( $order ),
				]
			);

		} catch ( RuntimeException $e ) {
			// Refund refused by the payment gateway: its message tells the merchant why.
			wpp_log( 'Order Priority Toggle Error: ' . $e->getMessage() );
			wp_send_json_error( $e->getMessage() );
		} catch ( Exception $e ) {
			wpp_log( 'Order Priority Toggle Error: ' . $e->getMessage() );
			wp_send_json_error( __( 'An error occurred while updating the order', 'woo-priority' ) );
		}
	}

	/**
	 * Add or remove priority on an order (meta, fee, note, caches).
	 * Shared by the AJAX toggle and the orders list bulk actions.
	 *
	 * @param WC_Order $order  Order to change.
	 * @param string   $action 'add' or 'remove'.
	 * @param bool     $bulk   Whether the change comes from a bulk action (changes the order note wording).
	 * @return bool False when nothing changed (no-op or locked order status).
	 */
	public function apply_priority_change( WC_Order $order, string $action, bool $bulk = false ): bool {
		if ( ! in_array( $action, [ 'add', 'remove' ], true ) ) {
			return false;
		}
		if ( in_array( $order->get_status(), [ 'completed', 'refunded', 'cancelled' ], true ) ) {
			return false;
		}

		$order_id     = $order->get_id();
		$fee_amount   = $action === 'add' ? Core_Fee::get_order_amount( $order ) : 0.0;
		$fee_label    = (string) get_option( 'wpp_fee_label', 'Priority Processing & Express Shipping' );
		$current_user = wp_get_current_user();
		$refunded     = false;
		$has_priority = $order->get_meta( '_priority_processing' ) === 'yes';

		if ( $action === 'add' ) {
			if ( $has_priority || $this->find_priority_fee( $order, $fee_label ) ) {
				return false;
			}

			$order->update_meta_data( '_priority_processing', 'yes' );
			$order->update_meta_data( '_requires_express_shipping', 'yes' );
			$order->update_meta_data( '_priority_fee_amount', $fee_amount );
			$order->update_meta_data( '_priority_service_level', 'express' );
			Core_Schedule::stamp_order( $order );

			if ( $fee_amount > 0 ) {
				$fee = new WC_Order_Item_Fee();
				$fee->set_name( $fee_label );
				$fee->set_amount( $fee_amount );
				$fee->set_total( $fee_amount );
				$fee->set_order_id( $order_id );
				Core_Fee::apply_tax_settings( $fee );
				$fee->add_meta_data( Frontend_Fees::FEE_META_KEY, Frontend_Fees::FEE_META_VALUE, true );
				$order->add_item( $fee );
				wpp_log( "Added priority fee of {$fee_amount} to order #{$order_id}" );
			}

			$order->add_order_note(
				$bulk
					? sprintf(
						/* translators: 1: user display name, 2: formatted fee */
						__( '⚡ Priority processing added by %1$s via bulk action. Fee: %2$s', 'woo-priority' ),
						$current_user->display_name,
						wc_price( $fee_amount )
					)
					: sprintf(
						/* translators: 1: user display name, 2: formatted fee */
						__( '⚡ Priority processing added by %1$s. Fee: %2$s', 'woo-priority' ),
						$current_user->display_name,
						wc_price( $fee_amount )
					),
				false
			);
		} else {
			$priority_fees = [];
			foreach ( $order->get_fees() as $fee_id => $fee ) {
				if ( Frontend_Fees::is_priority_fee( $fee, $fee_label ) ) {
					$priority_fees[ $fee_id ] = $fee;
				}
			}
			if ( ! $has_priority && ! $priority_fees ) {
				return false;
			}

			// Paid orders: refund the fee (setting) instead of deleting a line the customer paid for.
			// Throws RuntimeException when the gateway refuses, leaving the order untouched.
			$refunded = $this->refund_priority_fee( $order, $priority_fees );

			$order->delete_meta_data( '_priority_processing' );
			$order->delete_meta_data( '_requires_express_shipping' );
			$order->delete_meta_data( '_priority_fee_amount' );
			$order->delete_meta_data( '_priority_service_level' );
			$order->delete_meta_data( Core_Schedule::DISPATCH_META );
			$order->delete_meta_data( Frontend_Upgrade::PARENT_META );

			if ( ! $refunded ) {
				foreach ( array_keys( $priority_fees ) as $fee_id ) {
					$order->remove_item( $fee_id );
				}
			}

			$order->add_order_note(
				$bulk
					? sprintf(
						/* translators: %s: user display name */
						__( '❌ Priority processing removed by %s via bulk action', 'woo-priority' ),
						$current_user->display_name
					)
					: sprintf(
						/* translators: %s: user display name */
						__( '❌ Priority processing removed by %s', 'woo-priority' ),
						$current_user->display_name
					),
				false
			);
		}

		// A refund keeps the fee line, so the order total must stay as paid.
		if ( ! $refunded ) {
			$order->calculate_totals();
		}
		$order->save();

		if ( function_exists( 'wc_delete_shop_order_transients' ) ) {
			wc_delete_shop_order_transients( $order_id );
		}

		do_action( 'wpp_order_priority_toggled', $order_id, $action, $current_user->ID );

		$wpp = WooCommerce_Priority_Processing::instance();
		if ( $wpp->core_statistics ) {
			$wpp->core_statistics->clear_cache();
		}

		wpp_log( "Priority processing {$action}ed for order #{$order_id} by {$current_user->display_name}" );

		return true;
	}

	/**
	 * Whether removing priority from this order refunds the fee (setting on and order paid)
	 *
	 * @param WC_Order $order Order to check.
	 */
	public static function refund_applies( WC_Order $order ): bool {
		if ( get_option( 'wpp_refund_on_remove', '0' ) !== '1' || ! function_exists( 'wc_create_refund' ) ) {
			return false;
		}

		$upgrade_id = (int) $order->get_meta( Frontend_Upgrade::PARENT_META );
		if ( $upgrade_id > 0 ) {
			$upgrade = wc_get_order( $upgrade_id );
			return $upgrade instanceof WC_Order && $upgrade->is_paid() && $upgrade->get_remaining_refund_amount() > 0;
		}

		return method_exists( $order, 'is_paid' ) && $order->is_paid();
	}

	/**
	 * Refund the priority fee of a paid order
	 *
	 * Priority bought after purchase was paid with its own upgrade order, which is
	 * refunded as a whole; otherwise the fee lines of this order are refunded and kept.
	 *
	 * @param WC_Order                  $order Order losing priority.
	 * @param array<int, WC_Order_Item_Fee> $fees  Priority fee lines, keyed by item id.
	 * @return bool True when a refund was created on this order (its fee lines must stay).
	 * @throws RuntimeException When the payment gateway refuses the refund.
	 */
	private function refund_priority_fee( WC_Order $order, array $fees ): bool {
		if ( ! self::refund_applies( $order ) ) {
			return false;
		}

		$upgrade_id = (int) $order->get_meta( Frontend_Upgrade::PARENT_META );
		if ( $upgrade_id > 0 ) {
			$upgrade = wc_get_order( $upgrade_id );
			if ( $upgrade instanceof WC_Order ) {
				$this->create_refund( $upgrade, (float) $upgrade->get_remaining_refund_amount(), [] );
				$order->add_order_note(
					sprintf(
						/* translators: %s: order number */
						__( 'Priority fee refunded on upgrade order #%s.', 'woo-priority' ),
						$upgrade->get_order_number()
					),
					false
				);
			}
			return false;
		}

		$amount     = 0.0;
		$line_items = [];
		foreach ( $fees as $fee_id => $fee ) {
			// WooCommerce reports what was already refunded as positive amounts.
			$total = (float) $fee->get_total() - (float) $order->get_total_refunded_for_item( $fee_id, 'fee' );
			$taxes = [];
			foreach ( ( $fee->get_taxes()['total'] ?? [] ) as $rate_id => $tax ) {
				$taxes[ $rate_id ] = max( 0.0, (float) $tax - (float) $order->get_tax_refunded_for_item( $fee_id, $rate_id, 'fee' ) );
			}
			if ( $total <= 0 && array_sum( $taxes ) <= 0 ) {
				continue;
			}
			$line_items[ $fee_id ] = [
				'qty'          => 0,
				'refund_total' => $total,
				'refund_tax'   => $taxes,
			];
			$amount               += $total + array_sum( $taxes );
		}

		if ( $amount <= 0 ) {
			return false;
		}

		$this->create_refund( $order, $amount, $line_items );
		return true;
	}

	/**
	 * Create a refund, through the payment gateway when it supports refunds
	 *
	 * @param WC_Order                          $order      Order to refund.
	 * @param float                             $amount     Amount, taxes included.
	 * @param array<int, array<string, mixed>>  $line_items Refunded lines (empty for an amount-only refund).
	 * @throws RuntimeException When the refund fails.
	 */
	private function create_refund( WC_Order $order, float $amount, array $line_items ): void {
		$gateway   = function_exists( 'wc_get_payment_gateway_by_order' ) ? wc_get_payment_gateway_by_order( $order ) : false;
		$automatic = $gateway && $gateway->supports( 'refunds' ) && ( ! method_exists( $gateway, 'can_refund_order' ) || $gateway->can_refund_order( $order ) );

		$refund = wc_create_refund(
			[
				'amount'         => wc_format_decimal( $amount, wc_get_price_decimals() ),
				'reason'         => __( 'Priority processing removed', 'woo-priority' ),
				'order_id'       => $order->get_id(),
				'line_items'     => $line_items,
				'refund_payment' => $automatic,
				'restock_items'  => false,
			]
		);

		if ( is_wp_error( $refund ) ) {
			// The caller logs the message and returns it in a JSON error, which the
			// order screen shows with alert(): it is never printed as HTML.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new RuntimeException(
				sprintf(
					/* translators: %s: error message from WooCommerce or the payment gateway */
					__( 'The priority fee could not be refunded: %s', 'woo-priority' ),
					$refund->get_error_message()
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$order->add_order_note(
			$automatic
				? sprintf(
					/* translators: %s: formatted amount */
					__( 'Priority fee of %s refunded through the payment gateway.', 'woo-priority' ),
					wc_price( $amount, [ 'currency' => $order->get_currency() ] )
				)
				: sprintf(
					/* translators: %s: formatted amount */
					__( 'Refund of %s recorded for the priority fee. The payment method cannot refund automatically, so return the money to the customer manually.', 'woo-priority' ),
					wc_price( $amount, [ 'currency' => $order->get_currency() ] )
				),
			false
		);
	}

	/**
	 * Find the priority fee item on an order, if any
	 *
	 * @param WC_Order $order     Order to inspect.
	 * @param string   $fee_label Configured fee label.
	 */
	private function find_priority_fee( WC_Order $order, string $fee_label ): ?WC_Order_Item_Fee {
		foreach ( $order->get_fees() as $fee ) {
			if ( Frontend_Fees::is_priority_fee( $fee, $fee_label ) ) {
				return $fee;
			}
		}
		return null;
	}

	/**
	 * Enqueue scripts and styles for order admin pages
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function order_admin_scripts( string $hook ): void {
		global $post_type;
		$screen = get_current_screen();

		if (
			$post_type !== 'shop_order' &&
			! ( $screen && $screen->id === wc_get_page_screen_id( 'shop-order' ) ) &&
			! ( $screen && str_contains( $screen->id, 'shop_order' ) )
		) {
			return;
		}

		wp_enqueue_style( 'wpp-order-admin', WPP_PLUGIN_URL . 'assets/css/order-admin.css', [], WPP_VERSION );
		wp_enqueue_script( 'wpp-order-admin', WPP_PLUGIN_URL . 'assets/js/order-admin.js', [ 'jquery' ], WPP_VERSION, true );

		wp_localize_script(
			'wpp-order-admin',
			'wpp_order_admin',
			[
				'ajax_url'         => admin_url( 'admin-ajax.php' ),
				'error_title'      => __( 'Error:', 'woo-priority' ),
				'connection_error' => __( 'Connection error. Please try again.', 'woo-priority' ),
			]
		);
	}

	/**
	 * Display priority notice on the thank-you page
	 *
	 * @param int $order_id
	 */
	public function display_priority_on_thank_you( int $order_id ): void {
		if ( ! $order_id ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_priority_processing' ) !== 'yes' ) {
			return;
		}

		$fee_label = get_option( 'wpp_fee_label', 'Priority Processing & Express Shipping' );
		?>
		<div class="woocommerce-message wpp-priority-thank-you"
			style="background:#dcfce7;border-color:#22c55e;color:#166534;padding:15px;margin-bottom:20px;border-radius:4px;">
			<strong style="font-size:16px;display:flex;align-items:center;gap:8px;">
				<span style="font-size:24px;">⚡</span>
				<?php esc_html_e( 'Priority Processing Activated!', 'woo-priority' ); ?>
			</strong>
			<p style="margin:10px 0 0 32px;font-size:14px;">
				<?php
				printf(
					/* translators: %s: fee label */
					esc_html__( 'Your order includes %s. We\'ll process and ship your order as quickly as possible!', 'woo-priority' ),
					'<strong>' . esc_html( $fee_label ) . '</strong>'
				);
				?>
			</p>
			<?php
			$dispatch = get_option( 'wpp_dispatch_date_enabled', '0' ) === '1' ? Core_Schedule::get_order_dispatch_label( $order ) : '';
			if ( $dispatch !== '' ) :
				?>
				<p class="wpp-dispatch-date" style="margin:6px 0 0 32px;font-size:14px;">
					<?php
					/* translators: %s: "today", "tomorrow" or a date such as "Monday, 29 December" */
					printf( esc_html__( 'Estimated dispatch: %s', 'woo-priority' ), esc_html( $dispatch ) );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Display priority badge in order shipping section (admin)
	 *
	 * @param WC_Order $order
	 */
	public function display_priority_in_shipping_section( WC_Order $order ): void {
		if ( $order->get_meta( '_priority_processing' ) !== 'yes' ) {
			return;
		}
		?>
		<p style="margin-top: 10px;">
			⚡ <strong><?php esc_html_e( 'Priority Processing Active', 'woo-priority' ); ?></strong>
		</p>
		<?php
	}
}
