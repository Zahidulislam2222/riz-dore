<?php
/**
 * Connects order status changes to places in slots.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Slots;

/** Confirms and releases places when an order changes. */
final class OrderSlots {

	/** Connect to order status changes. */
	public static function register(): void {
		add_action( 'woocommerce_order_status_processing', array( self::class, 'confirm' ), 5 );
		add_action( 'woocommerce_order_status_completed', array( self::class, 'confirm' ), 5 );
		add_action( 'woocommerce_order_status_cancelled', array( self::class, 'release' ), 5 );
		add_action( 'woocommerce_order_status_refunded', array( self::class, 'release' ), 5 );
	}

	/** Paid, or a pay-later order that was accepted. */
	public static function confirm( int $order_id ): void {
		$state = Holds::confirm( $order_id );
		if ( null !== $state ) {
			/**
			 * An order is final for the first time: the kitchen and the emails start here.
			 *
			 * @param int    $order_id Order id.
			 * @param string $state    "confirmed" or "needs_call".
			 */
			do_action( 'rd_order_confirmed', $order_id, $state );
		}
	}

	/** Cancelled or fully refunded. */
	public static function release( int $order_id ): void {
		if ( Holds::release( $order_id ) ) {
			/**
			 * An order gave its place back.
			 *
			 * @param int $order_id Order id.
			 */
			do_action( 'rd_order_released', $order_id );
		}
	}

	/** Cancel unpaid orders whose place ran out. */
	public static function expire(): void {
		foreach ( Holds::expired() as $order_id ) {
			if ( ! Holds::release( $order_id, true ) ) {
				continue;
			}
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order && $order->has_status( array( 'pending', 'failed', 'checkout-draft' ) ) ) {
				$order->update_status( 'cancelled', 'Unpaid: the reserved time ran out.' );
			}
		}
	}
}
