<?php
/**
 * Post-purchase priority upgrade
 *
 * Lets a customer add priority processing to an order that is still being
 * handled, from My Account. The fee is paid with a small separate "upgrade"
 * order (only the fee line), so the original payment is never touched; once
 * that order is paid the original order becomes a priority order.
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.10.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Frontend_Upgrade {

	public const ACTION = 'wpp_upgrade_order';

	/** On the upgrade order: id of the order it upgrades. */
	public const UPGRADE_META = '_wpp_upgrade_for';

	/** On the upgraded order: id of the paid upgrade order. */
	public const PARENT_META = '_wpp_upgrade_order_id';

	/** On the original order: id of an upgrade order still awaiting payment. */
	public const PENDING_META = '_wpp_upgrade_pending';

	/** On the upgrade order: set once the original order was upgraded. */
	public const APPLIED_META = '_wpp_upgrade_applied';

	public const CREATED_VIA = 'wpp_priority_upgrade';

	/** Order statuses in which priority can still be added. */
	public const UPGRADABLE_STATUSES = array( 'processing', 'on-hold' );

	public function __construct() {
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_offer' ), 5 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'add_list_action' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_complete_upgrade' ), 10, 4 );
	}

	/**
	 * Whether customers may upgrade their orders.
	 */
	public static function is_enabled(): bool {
		return get_option( 'wpp_enabled', '0' ) === '1' && get_option( 'wpp_upgrade_enabled', '0' ) === '1';
	}

	/**
	 * Why a user cannot upgrade an order, or '' when they can.
	 */
	public static function get_ineligibility_reason( \WC_Order $order, int $user_id ): string {
		if ( ! self::is_enabled() ) {
			return 'disabled';
		}
		if ( $user_id <= 0 || (int) $order->get_customer_id() !== $user_id ) {
			return 'owner';
		}
		if ( $order->get_created_via() === self::CREATED_VIA ) {
			return 'upgrade_order';
		}
		if ( $order->get_meta( '_priority_processing' ) === 'yes' ) {
			return 'already_priority';
		}
		if ( ! in_array( $order->get_status(), self::UPGRADABLE_STATUSES, true ) ) {
			return 'status';
		}
		if ( ! Core_Permissions::user_can_access( $user_id ) ) {
			return 'access';
		}
		if ( Core_Limits::is_limit_reached() ) {
			return 'limit';
		}
		if ( Core_Fee::order_has_excluded_items( $order ) ) {
			return 'excluded';
		}

		return '';
	}

	/**
	 * Upgrade order created for this order and still awaiting payment, if any.
	 */
	public static function get_pending_upgrade( \WC_Order $order ): ?\WC_Order {
		$id = (int) $order->get_meta( self::PENDING_META );
		if ( $id <= 0 ) {
			return null;
		}

		$upgrade = wc_get_order( $id );

		return $upgrade instanceof \WC_Order && $upgrade->has_status( array( 'pending', 'failed' ) ) ? $upgrade : null;
	}

	/**
	 * Offer on My Account > Orders > View order.
	 */
	public function render_offer( \WC_Order $order ): void {
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return;
		}
		if ( '' !== self::get_ineligibility_reason( $order, get_current_user_id() ) ) {
			return;
		}

		$amount  = Core_Fee::get_order_amount( $order );
		$pending = self::get_pending_upgrade( $order );
		?>
		<section id="wpp-upgrade" class="wpp-upgrade-offer" style="background:#f8f9fa;border:2px solid #dee2e6;border-radius:6px;padding:16px 20px;margin:20px 0;">
			<h3 style="margin:0 0 8px;font-size:16px;">⚡ <?php esc_html_e( 'Need it faster?', 'woo-priority' ); ?></h3>
			<p style="margin:0 0 12px;">
				<?php
				echo esc_html(
					$amount > 0
						? sprintf(
							/* translators: %s: formatted fee */
							__( 'Add priority processing to this order for %s. We will handle it ahead of standard orders.', 'woo-priority' ),
							Core_Fee::plain_price( $amount, array( 'currency' => $order->get_currency() ) )
						)
						: __( 'Priority processing is free for this order. We will handle it ahead of standard orders.', 'woo-priority' )
				);
				?>
			</p>
			<?php if ( $pending ) : ?>
				<a class="button wpp-upgrade-pay" href="<?php echo esc_url( $pending->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'Complete the priority payment', 'woo-priority' ); ?></a>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->get_id() ); ?>" />
					<?php wp_nonce_field( self::ACTION . '_' . $order->get_id(), 'wpp_upgrade_nonce' ); ?>
					<button type="submit" class="button wpp-upgrade-button"><?php esc_html_e( 'Add priority processing', 'woo-priority' ); ?></button>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * "Add priority" action in the My Account orders list.
	 *
	 * @param array<string, array<string, string>> $actions Actions.
	 * @param \WC_Order                             $order   Order.
	 * @return array<string, array<string, string>>
	 */
	public function add_list_action( $actions, $order ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( $order instanceof \WC_Order && '' === self::get_ineligibility_reason( $order, get_current_user_id() ) ) {
			$actions['wpp_upgrade'] = array(
				'url'  => $order->get_view_order_url() . '#wpp-upgrade',
				'name' => __( 'Add priority', 'woo-priority' ),
			);
		}

		return $actions;
	}

	/**
	 * Handle the upgrade form (admin-post.php, logged-in customers only).
	 */
	public function handle_request(): void {
		$order_id = absint( $_POST['order_id'] ?? 0 );
		$nonce    = sanitize_text_field( wp_unslash( $_POST['wpp_upgrade_nonce'] ?? '' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;

		if ( ! $order instanceof \WC_Order || ! wp_verify_nonce( $nonce, self::ACTION . '_' . $order_id ) ) {
			wp_safe_redirect( wc_get_account_endpoint_url( 'orders' ) );
			exit;
		}

		$back = $order->get_view_order_url();

		if ( '' !== self::get_ineligibility_reason( $order, get_current_user_id() ) ) {
			wc_add_notice( __( 'Priority processing can no longer be added to this order.', 'woo-priority' ), 'error' );
			wp_safe_redirect( $back );
			exit;
		}

		$pending = self::get_pending_upgrade( $order );
		if ( $pending ) {
			wp_safe_redirect( $pending->get_checkout_payment_url() );
			exit;
		}

		$amount = Core_Fee::get_order_amount( $order );
		if ( $amount <= 0 ) {
			self::apply_upgrade( $order, 0.0, null );
			wc_add_notice( __( 'Priority processing was added to your order.', 'woo-priority' ) );
			wp_safe_redirect( $back );
			exit;
		}

		try {
			$upgrade = self::create_upgrade_order( $order, $amount );
		} catch ( Exception $e ) {
			wpp_log( 'Priority upgrade order could not be created: ' . $e->getMessage() );
			wc_add_notice( __( 'Something went wrong. Please try again.', 'woo-priority' ), 'error' );
			wp_safe_redirect( $back );
			exit;
		}

		wp_safe_redirect( $upgrade->get_checkout_payment_url() );
		exit;
	}

	/**
	 * Create the pending order that holds only the priority fee.
	 *
	 * @throws Exception When WooCommerce cannot create the order.
	 */
	public static function create_upgrade_order( \WC_Order $order, float $amount ): \WC_Order {
		$upgrade = wc_create_order(
			array(
				'customer_id' => $order->get_customer_id(),
				'created_via' => self::CREATED_VIA,
			)
		);
		if ( is_wp_error( $upgrade ) ) {
			throw new Exception( $upgrade->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the caller only logs it; the customer sees a generic notice.
		}

		$upgrade->set_currency( $order->get_currency() );
		$upgrade->set_prices_include_tax( $order->get_prices_include_tax() );
		$upgrade->set_address( $order->get_address( 'billing' ), 'billing' );
		$upgrade->set_address( $order->get_address( 'shipping' ), 'shipping' );

		$fee = new \WC_Order_Item_Fee();
		$fee->set_name(
			sprintf(
				/* translators: 1: fee label, 2: order number */
				__( '%1$s (order #%2$s)', 'woo-priority' ),
				(string) get_option( 'wpp_fee_label', __( 'Priority Processing & Express Shipping', 'woo-priority' ) ),
				$order->get_order_number()
			)
		);
		$fee->set_amount( (string) $amount );
		$fee->set_total( (string) $amount );
		Core_Fee::apply_tax_settings( $fee );
		$fee->add_meta_data( Frontend_Fees::FEE_META_KEY, Frontend_Fees::FEE_META_VALUE, true );
		$upgrade->add_item( $fee );

		$upgrade->update_meta_data( self::UPGRADE_META, $order->get_id() );
		$upgrade->calculate_totals( wc_tax_enabled() );
		$upgrade->set_status( 'pending' );
		$upgrade->save();
		$upgrade->add_order_note(
			sprintf(
				/* translators: %s: order number */
				__( 'Priority processing upgrade for order #%s. Paying this order adds priority processing to it.', 'woo-priority' ),
				$order->get_order_number()
			)
		);

		$order->update_meta_data( self::PENDING_META, $upgrade->get_id() );
		$order->save();

		return $upgrade;
	}

	/**
	 * Once an upgrade order is paid, upgrade the original order and complete the fee-only order.
	 *
	 * @param int       $order_id Order id.
	 * @param string    $from     Previous status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order.
	 */
	public function maybe_complete_upgrade( $order_id, $from, $to, $order = null ): void {
		if ( ! in_array( $to, array( 'processing', 'completed' ), true ) ) {
			return;
		}

		$upgrade = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $upgrade instanceof \WC_Order ) {
			return;
		}

		$parent_id = (int) $upgrade->get_meta( self::UPGRADE_META );
		if ( $parent_id <= 0 || $upgrade->get_meta( self::APPLIED_META ) === 'yes' ) {
			return;
		}

		$upgrade->update_meta_data( self::APPLIED_META, 'yes' );
		$upgrade->save_meta_data();

		$parent = wc_get_order( $parent_id );
		if ( $parent instanceof \WC_Order ) {
			if ( $parent->get_meta( '_priority_processing' ) === 'yes' ) {
				$parent->add_order_note(
					sprintf(
						/* translators: %s: order number */
						__( 'Upgrade order #%s was paid, but this order already had priority processing. Consider refunding the upgrade order.', 'woo-priority' ),
						$upgrade->get_order_number()
					)
				);
			} else {
				self::apply_upgrade( $parent, self::get_fee_total( $upgrade ), $upgrade );
			}
		}

		// Nothing ships for a fee-only order.
		if ( 'processing' === $to ) {
			$upgrade->update_status( 'completed', __( 'Priority upgrade applied.', 'woo-priority' ) );
		}
	}

	/**
	 * Make an order a priority order after purchase.
	 *
	 * @param \WC_Order      $order   Order to upgrade.
	 * @param float          $amount  Fee paid (without tax).
	 * @param \WC_Order|null $upgrade Paid upgrade order (null for a free upgrade).
	 */
	public static function apply_upgrade( \WC_Order $order, float $amount, ?\WC_Order $upgrade ): void {
		$order->update_meta_data( '_priority_processing', 'yes' );
		$order->update_meta_data( '_requires_express_shipping', 'yes' );
		$order->update_meta_data( '_priority_fee_amount', $amount );
		$order->update_meta_data( '_priority_service_level', 'express' );
		Core_Schedule::stamp_order( $order );
		$order->delete_meta_data( self::PENDING_META );
		if ( $upgrade ) {
			$order->update_meta_data( self::PARENT_META, $upgrade->get_id() );
		}

		$order->add_order_note(
			$upgrade
				? sprintf(
					/* translators: 1: order number, 2: formatted fee */
					__( '⚡ Priority processing added by the customer after purchase (upgrade order #%1$s, %2$s).', 'woo-priority' ),
					$upgrade->get_order_number(),
					wc_price( $amount, array( 'currency' => $order->get_currency() ) )
				)
				: __( '⚡ Priority processing added by the customer after purchase (free).', 'woo-priority' )
		);
		$order->save();

		Core_Limits::flush_cache();
		$plugin = WooCommerce_Priority_Processing::instance();
		if ( $plugin->core_statistics ) {
			$plugin->core_statistics->clear_cache();
		}

		do_action( 'wpp_priority_order_upgraded', $order, $amount, $upgrade );
	}

	/**
	 * Priority fee paid on an upgrade order (without tax).
	 */
	private static function get_fee_total( \WC_Order $upgrade ): float {
		$total = 0.0;
		foreach ( $upgrade->get_fees() as $fee ) {
			if ( Frontend_Fees::FEE_META_VALUE === $fee->get_meta( Frontend_Fees::FEE_META_KEY, true ) ) {
				$total += (float) $fee->get_total();
			}
		}

		return $total;
	}
}
