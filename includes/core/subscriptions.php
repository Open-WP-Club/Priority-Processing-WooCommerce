<?php
/**
 * WooCommerce Subscriptions guard
 *
 * Priority processing belongs to the order it was bought with. WooCommerce
 * Subscriptions copies order meta to the subscription and from there to every
 * renewal (and resubscribe) order, which would turn each renewal into a free
 * priority order: counted in the statistics and the daily limit and flagged as
 * overdue. This keeps the priority meta out of those copies.
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.10.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Core_Subscriptions {

	/** Copy types of wcs_copy_order_meta() that must not carry priority. */
	public const COPY_TYPES = [ 'subscription', 'renewal_order', 'resubscribe_order' ];

	public function __construct() {
		foreach ( self::COPY_TYPES as $type ) {
			add_filter( "wc_subscriptions_{$type}_data", [ $this, 'filter_copied_meta' ] );
		}

		// Safety net for versions that copy meta another way.
		add_filter( 'wcs_renewal_order_created', [ $this, 'clean_new_order' ] );
		add_filter( 'wcs_resubscribe_order_created', [ $this, 'clean_new_order' ] );
	}

	/**
	 * Order meta keys that describe priority on one order and must not be copied.
	 *
	 * @return string[]
	 */
	public static function get_meta_keys(): array {
		return [
			'_priority_processing',
			'_requires_express_shipping',
			'_priority_fee_amount',
			'_priority_service_level',
			'_wpp_dispatch_by',
			'_wpp_upgrade_for',
			'_wpp_upgrade_order_id',
			'_wpp_upgrade_pending',
			'_wpp_upgrade_applied',
		];
	}

	/**
	 * Remove priority meta from the data Subscriptions is about to copy.
	 *
	 * Accepts both shapes Subscriptions has used: meta_key => value, and a list
	 * of rows with a 'meta_key' entry.
	 *
	 * @param mixed $data Meta data to copy.
	 * @return mixed
	 */
	public function filter_copied_meta( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		$keys = self::get_meta_keys();
		foreach ( $data as $index => $row ) {
			$key = is_string( $index ) ? $index : null;
			if ( is_array( $row ) && isset( $row['meta_key'] ) ) {
				$key = (string) $row['meta_key'];
			} elseif ( is_object( $row ) && isset( $row->meta_key ) ) {
				$key = (string) $row->meta_key;
			}

			if ( $key !== null && in_array( $key, $keys, true ) ) {
				unset( $data[ $index ] );
			}
		}

		return $data;
	}

	/**
	 * Remove priority meta from a renewal or resubscribe order once it exists.
	 *
	 * @param mixed $order New order.
	 * @return mixed
	 */
	public function clean_new_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return $order;
		}

		$changed = false;
		foreach ( self::get_meta_keys() as $key ) {
			if ( $order->get_meta( $key ) !== '' ) {
				$order->delete_meta_data( $key );
				$changed = true;
			}
		}

		if ( $changed ) {
			$order->save();
		}

		return $order;
	}
}
