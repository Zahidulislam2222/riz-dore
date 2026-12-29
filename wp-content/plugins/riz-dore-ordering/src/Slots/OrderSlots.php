<?php
/**
 * Connects order status changes to places in slots.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Slots;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Fulfilment\CheckoutRules;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Text;

/** Confirms and releases places when an order changes. */
final class OrderSlots {

	/** Connect to order status changes. */
	public static function register(): void {
		add_action( 'woocommerce_order_status_processing', array( self::class, 'confirm' ), 5 );
		add_action( 'woocommerce_order_status_completed', array( self::class, 'confirm' ), 5 );
		foreach ( Kitchen::between() as $status ) {
			// Normally confirmed long before. This is for a cancelled order that somebody opens again in the dashboard.
			add_action( 'woocommerce_order_status_' . $status, array( self::class, 'reopen' ), 5 );
		}
		add_action( 'woocommerce_order_status_cancelled', array( self::class, 'release' ), 5 );
		add_action( 'woocommerce_order_status_refunded', array( self::class, 'release' ), 5 );
	}

	/** Opened again by hand. A tablet that is a moment late must not bring back an order that was just cancelled and refunded. */
	public static function reopen( int $order_id ): void {
		if ( ! Kitchen::is_moving() ) {
			self::confirm( $order_id );
		}
	}

	/** Paid, or a pay-later order that was accepted. */
	public static function confirm( int $order_id ): void {
		$order = wc_get_order( $order_id );
		// The customer changed the order between our check and the payment: a person must look at it.
		$changed = $order instanceof \WC_Order && '' !== (string) $order->get_meta( CheckoutRules::ACCEPTED ) && ! CheckoutRules::accepted( $order );
		if ( $order instanceof \WC_Order && null === Holds::find( $order_id ) ) {
			// Typed in by hand in the dashboard: it has no time, so the kitchen cannot plan it.
			$order->add_order_note( Text::get( 'kitchen.no_time_note' ) );
			return;
		}
		$state = Holds::confirm( $order_id, $changed );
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

	/**
	 * Free the places of unpaid orders. The order itself stays open for a day: a slow bank can still
	 * confirm the payment, and then the order takes a place again or the restaurant calls the customer.
	 */
	public static function expire(): void {
		foreach ( Holds::expired() as $order_id ) {
			Holds::release( $order_id, true );
		}
		$orders = wc_get_orders(
			array(
				'limit'        => 50,
				'type'         => 'shop_order',
				'status'       => array( 'pending', 'failed' ),
				'date_created' => '<' . ( time() - HOUR_IN_SECONDS * Config::int( 'slots.cancel_unpaid_hours' ) ),
			)
		);
		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			$order->update_status( 'cancelled', 'Unpaid after a day.' );
		}
	}
}
