<?php
/**
 * Priority fee rules
 *
 * Works out how much priority processing costs for a cart or an order: a fixed
 * amount or a percentage of the products subtotal (with optional minimum and
 * maximum), free above a subtotal, for chosen user roles or with a coupon, and
 * unavailable when the cart holds an excluded product or category.
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.10.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Core_Fee {

	public const TYPE_FIXED   = 'fixed';
	public const TYPE_PERCENT = 'percent';

	/** Coupon meta: the coupon makes priority processing free. */
	public const COUPON_META = '_wpp_free_priority';

	/** Product meta: the product cannot be ordered with priority processing. */
	public const PRODUCT_META = '_wpp_exclude_priority';

	public const FREE_THRESHOLD = 'threshold';
	public const FREE_ROLE      = 'role';
	public const FREE_COUPON    = 'coupon';

	/**
	 * Register the coupon and product edit-screen checkboxes.
	 */
	public function __construct() {
		add_action( 'woocommerce_coupon_options', array( $this, 'render_coupon_option' ), 10, 2 );
		add_action( 'woocommerce_coupon_options_save', array( $this, 'save_coupon_option' ), 10, 2 );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_product_option' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_option' ) );
	}

	/**
	 * Fee settings, normalised.
	 *
	 * @return array{type: string, amount: float, percent: float, min: float, max: float}
	 */
	public static function get_settings(): array {
		return array(
			'type'    => get_option( 'wpp_fee_type', self::TYPE_FIXED ) === self::TYPE_PERCENT ? self::TYPE_PERCENT : self::TYPE_FIXED,
			'amount'  => max( 0.0, (float) get_option( 'wpp_fee_amount', '5.00' ) ),
			'percent' => min( 100.0, max( 0.0, (float) get_option( 'wpp_fee_percent', '0' ) ) ),
			'min'     => max( 0.0, (float) get_option( 'wpp_fee_min', '0' ) ),
			'max'     => max( 0.0, (float) get_option( 'wpp_fee_max', '0' ) ),
		);
	}

	/**
	 * Fee for a products subtotal, before any free-priority rule.
	 *
	 * @param float                     $subtotal Products subtotal.
	 * @param array<string, mixed>|null $settings Settings (read from the options when null).
	 */
	public static function calculate( float $subtotal, ?array $settings = null ): float {
		$settings = $settings ?? self::get_settings();

		if ( self::TYPE_PERCENT === $settings['type'] ) {
			$amount = max( 0.0, $subtotal ) * (float) $settings['percent'] / 100;
			if ( (float) $settings['min'] > 0 ) {
				$amount = max( $amount, (float) $settings['min'] );
			}
			if ( (float) $settings['max'] > 0 ) {
				$amount = min( $amount, (float) $settings['max'] );
			}
		} else {
			$amount = (float) $settings['amount'];
		}

		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;

		return round( max( 0.0, $amount ), $decimals );
	}

	/**
	 * Whether the priority fee is taxed (setting "Fee Tax Status").
	 */
	public static function is_taxable(): bool {
		return 'none' !== get_option( 'wpp_fee_tax_status', 'taxable' );
	}

	/**
	 * Tax class of the priority fee: '' is the standard rate.
	 */
	public static function get_tax_class(): string {
		$class = (string) get_option( 'wpp_fee_tax_class', '' );

		return 'standard' === $class ? '' : $class;
	}

	/**
	 * Tax class choices for the settings: '' => Standard, then the store's own classes.
	 *
	 * @return array<string, string>
	 */
	public static function get_tax_class_options(): array {
		$options = [ '' => __( 'Standard', 'woo-priority' ) ];
		if ( class_exists( 'WC_Tax' ) ) {
			foreach ( \WC_Tax::get_tax_classes() as $name ) {
				$options[ sanitize_title( $name ) ] = $name;
			}
		}

		return $options;
	}

	/**
	 * Give an order fee line the configured tax status and class.
	 */
	public static function apply_tax_settings( \WC_Order_Item_Fee $fee ): void {
		$fee->set_tax_status( self::is_taxable() ? 'taxable' : 'none' );
		$fee->set_tax_class( self::get_tax_class() );
	}

	/**
	 * Fee for the current cart (0 when a free-priority rule applies).
	 */
	public static function get_cart_amount(): float {
		$cart = self::get_cart();
		if ( '' !== self::get_free_reason_for_cart() ) {
			return 0.0;
		}

		return self::calculate( $cart ? (float) $cart->get_subtotal() : 0.0 );
	}

	/**
	 * Fee for an existing order (0 when a free-priority rule applies).
	 */
	public static function get_order_amount( \WC_Order $order ): float {
		if ( '' !== self::get_free_reason_for_order( $order ) ) {
			return 0.0;
		}

		return self::calculate( method_exists( $order, 'get_subtotal' ) ? (float) $order->get_subtotal() : 0.0 );
	}

	/**
	 * Why priority is free for the current cart, or '' when it is not.
	 */
	public static function get_free_reason_for_cart(): string {
		$cart = self::get_cart();
		if ( ! $cart ) {
			return '';
		}

		if ( self::meets_free_threshold( (float) $cart->get_subtotal() ) ) {
			return self::FREE_THRESHOLD;
		}

		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && self::roles_grant_free( (array) ( wp_get_current_user()->roles ?? array() ) ) ) {
			return self::FREE_ROLE;
		}

		if ( method_exists( $cart, 'get_applied_coupons' ) && self::coupons_grant_free( (array) $cart->get_applied_coupons() ) ) {
			return self::FREE_COUPON;
		}

		return '';
	}

	/**
	 * Why priority is free for an order, or '' when it is not.
	 */
	public static function get_free_reason_for_order( \WC_Order $order ): string {
		if ( method_exists( $order, 'get_subtotal' ) && self::meets_free_threshold( (float) $order->get_subtotal() ) ) {
			return self::FREE_THRESHOLD;
		}

		$customer_id = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
		if ( $customer_id > 0 && function_exists( 'get_userdata' ) ) {
			$user = get_userdata( $customer_id );
			if ( $user && self::roles_grant_free( (array) $user->roles ) ) {
				return self::FREE_ROLE;
			}
		}

		if ( method_exists( $order, 'get_coupon_codes' ) && self::coupons_grant_free( (array) $order->get_coupon_codes() ) ) {
			return self::FREE_COUPON;
		}

		return '';
	}

	/**
	 * Subtotal from which priority is free (0 = never).
	 */
	public static function get_free_threshold(): float {
		return max( 0.0, (float) get_option( 'wpp_free_threshold', '0' ) );
	}

	/**
	 * Whether a subtotal reaches the free-priority threshold.
	 */
	public static function meets_free_threshold( float $subtotal ): bool {
		$threshold = self::get_free_threshold();

		return $threshold > 0 && $subtotal >= $threshold;
	}

	/**
	 * Whether any of the roles gets priority for free.
	 *
	 * @param string[] $roles User roles.
	 */
	public static function roles_grant_free( array $roles ): bool {
		$free_roles = get_option( 'wpp_free_roles', array() );

		return is_array( $free_roles ) && array_intersect( $roles, $free_roles ) !== array();
	}

	/**
	 * Whether any of the coupons is marked "Free priority processing".
	 *
	 * @param string[] $codes Coupon codes.
	 */
	public static function coupons_grant_free( array $codes ): bool {
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return false;
		}

		foreach ( $codes as $code ) {
			$coupon = new \WC_Coupon( (string) $code );
			if ( $coupon->get_id() && 'yes' === $coupon->get_meta( self::COUPON_META ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Customer-facing hint about free priority ('' when there is none to show).
	 */
	public static function get_free_hint(): string {
		$threshold = self::get_free_threshold();
		if ( $threshold <= 0 || '' !== self::get_free_reason_for_cart() ) {
			return '';
		}

		return sprintf(
			/* translators: %s: formatted subtotal */
			__( 'Free for orders over %s', 'woo-priority' ),
			self::plain_price( $threshold )
		);
	}

	/**
	 * Product categories excluded from priority processing, child categories included.
	 *
	 * @return int[]
	 */
	public static function get_excluded_category_ids(): array {
		$ids = get_option( 'wpp_excluded_categories', array() );
		$ids = is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();

		if ( $ids && function_exists( 'get_term_children' ) ) {
			foreach ( $ids as $id ) {
				$children = get_term_children( $id, 'product_cat' );
				if ( is_array( $children ) ) {
					$ids = array_merge( $ids, array_map( 'absint', $children ) );
				}
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether a product (parent product id for variations) is excluded.
	 *
	 * @param int        $product_id   Product id.
	 * @param int[]|null $category_ids Excluded categories (looked up when null).
	 */
	public static function is_product_excluded( int $product_id, ?array $category_ids = null ): bool {
		if ( $product_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'get_post_meta' ) && 'yes' === get_post_meta( $product_id, self::PRODUCT_META, true ) ) {
			return true;
		}

		$category_ids = $category_ids ?? self::get_excluded_category_ids();

		return $category_ids && function_exists( 'has_term' ) && has_term( $category_ids, 'product_cat', $product_id );
	}

	/**
	 * Whether the current cart holds a product that cannot get priority processing.
	 */
	public static function cart_has_excluded_items(): bool {
		$cart = self::get_cart();
		if ( ! $cart || ! method_exists( $cart, 'get_cart' ) ) {
			return false;
		}

		$category_ids = self::get_excluded_category_ids();
		foreach ( $cart->get_cart() as $item ) {
			if ( self::is_product_excluded( (int) ( $item['product_id'] ?? 0 ), $category_ids ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an order holds a product that cannot get priority processing.
	 */
	public static function order_has_excluded_items( \WC_Order $order ): bool {
		if ( ! method_exists( $order, 'get_items' ) ) {
			return false;
		}

		$category_ids = self::get_excluded_category_ids();
		foreach ( $order->get_items() as $item ) {
			if ( method_exists( $item, 'get_product_id' ) && self::is_product_excluded( (int) $item->get_product_id(), $category_ids ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Customer-facing notice shown instead of the option when the cart holds an excluded product.
	 */
	public static function get_excluded_message(): string {
		return __( 'Priority processing is not available for some of the products in your cart.', 'woo-priority' );
	}

	/**
	 * Price text for the option: "(+ $5.00)" or "(Free)".
	 */
	public static function get_price_html( float $amount ): string {
		if ( $amount <= 0 && '' !== self::get_free_reason_for_cart() ) {
			return esc_html__( '(Free)', 'woo-priority' );
		}

		return '(+ ' . wc_price( $amount ) . ')';
	}

	/**
	 * "Free priority processing" checkbox on the coupon General tab.
	 *
	 * @param int        $coupon_id Coupon id.
	 * @param \WC_Coupon $coupon    Coupon.
	 */
	public function render_coupon_option( $coupon_id, $coupon = null ): void {
		if ( ! function_exists( 'woocommerce_wp_checkbox' ) ) {
			return;
		}

		woocommerce_wp_checkbox(
			array(
				'id'          => self::COUPON_META,
				'label'       => __( 'Free priority processing', 'woo-priority' ),
				'description' => __( 'Check this box if the coupon makes priority processing free.', 'woo-priority' ),
				'value'       => $coupon instanceof \WC_Coupon ? ( $coupon->get_meta( self::COUPON_META ) ?: 'no' ) : 'no',
			)
		);
	}

	/**
	 * Save the coupon checkbox. WooCommerce verified the nonce before this runs.
	 *
	 * @param int        $coupon_id Coupon id.
	 * @param \WC_Coupon $coupon    Coupon.
	 */
	public function save_coupon_option( $coupon_id, $coupon = null ): void {
		if ( ! $coupon instanceof \WC_Coupon ) {
			return;
		}

		$coupon->update_meta_data( self::COUPON_META, isset( $_POST[ self::COUPON_META ] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$coupon->save_meta_data();
	}

	/**
	 * "Exclude from priority processing" checkbox on the product General tab.
	 */
	public function render_product_option(): void {
		if ( ! function_exists( 'woocommerce_wp_checkbox' ) ) {
			return;
		}

		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => self::PRODUCT_META,
				'label'       => __( 'Exclude from priority processing', 'woo-priority' ),
				'description' => __( 'Hide the priority processing option when this product is in the cart.', 'woo-priority' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Save the product checkbox. WooCommerce verified the nonce before this runs.
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public function save_product_option( $product ): void {
		if ( ! is_object( $product ) || ! method_exists( $product, 'update_meta_data' ) ) {
			return;
		}

		$product->update_meta_data( self::PRODUCT_META, isset( $_POST[ self::PRODUCT_META ] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Formatted price as plain text ("$100.00", not "&#36;100.00" markup), for strings
	 * the Checkout Block renders as text.
	 *
	 * @param float                $amount Amount.
	 * @param array<string, mixed> $args   wc_price() arguments.
	 */
	public static function plain_price( float $amount, array $args = array() ): string {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Current cart, if any.
	 */
	private static function get_cart(): ?object {
		return function_exists( 'WC' ) && WC() && isset( WC()->cart ) && WC()->cart ? WC()->cart : null;
	}
}
