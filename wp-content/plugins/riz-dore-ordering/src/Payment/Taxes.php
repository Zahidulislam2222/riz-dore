<?php
/**
 * GST and QST: each tax is rounded once, on the whole order, and the total is the sum of what is shown.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Payment;

/** WooCommerce rounds both taxes together, which can be one cent away from the two amounts on the screen. */
final class Taxes {

	/** Connect to cart and order totals. */
	public static function register(): void {
		add_action( 'woocommerce_after_calculate_totals', array( self::class, 'fix_cart' ), 5 );
		add_action( 'woocommerce_order_after_calculate_totals', array( self::class, 'fix_order' ), 5, 2 );
	}

	/** Cart: total = food + delivery + rounded GST + rounded QST. */
	public static function fix_cart( \WC_Cart $cart ): void {
		$taxes = array();
		foreach ( array( $cart->get_cart_contents_taxes(), $cart->get_shipping_taxes(), $cart->get_fee_taxes() ) as $group ) {
			foreach ( $group as $rate => $amount ) {
				$taxes[ $rate ] = ( $taxes[ $rate ] ?? 0 ) + (float) $amount;
			}
		}
		$tax = array_sum( array_map( static fn( float $amount ): float => round( $amount, 2 ), $taxes ) );
		$cart->set_total_tax( (string) $tax );
		$cart->set_total( (string) round( (float) $cart->get_cart_contents_total() + (float) $cart->get_shipping_total() + (float) $cart->get_fee_total() + $tax, 2 ) );
	}

	/** Order: the same rule, written into its tax lines. WooCommerce saves the order after this. */
	public static function fix_order( bool $and_taxes, \WC_Abstract_Order $order ): void {
		$food     = 0.0;
		$delivery = 0.0;
		foreach ( $order->get_taxes() as $line ) {
			$whole = round( (float) $line->get_tax_total() + (float) $line->get_shipping_tax_total(), 2 );
			$part  = round( (float) $line->get_shipping_tax_total(), 2 );
			$line->set_shipping_tax_total( (string) $part );
			$line->set_tax_total( (string) round( $whole - $part, 2 ) );
			$line->save();
			$food     += $whole - $part;
			$delivery += $part;
		}
		$items = 0.0;
		foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item ) {
			$items += $item instanceof \WC_Order_Item_Product || $item instanceof \WC_Order_Item_Fee ? (float) $item->get_total() : 0;
		}
		$order->set_cart_tax( (string) round( $food, 2 ) );
		$order->set_shipping_tax( (string) round( $delivery, 2 ) );
		$order->set_total( (string) round( $items + (float) $order->get_shipping_total() + $food + $delivery, 2 ) );
	}
}
