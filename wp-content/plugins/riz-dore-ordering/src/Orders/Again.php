<?php
/**
 * Order the same meal again.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Orders;

/** Puts the dishes of an old order in the cart, with today's prices and rules. */
final class Again {

	/** Fill the cart. Returns how many dishes could not be added, for example because they are sold out. */
	public static function fill_cart( \WC_Order $order ): int {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		$missing = 0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$chosen = $item->get_meta( '_rd_chosen' );
			$key    = false;
			try {
				$product = wc_get_product( $item->get_product_id() );
				if ( $product instanceof \WC_Product && $product->is_purchasable() && $product->is_in_stock() && 'publish' === $product->get_status() ) {
					$key = WC()->cart->add_to_cart( $product->get_id(), $item->get_quantity(), 0, array(), array( 'rd' => array( 'choices' => is_array( $chosen ) ? $chosen : array() ) ) );
				}
			} catch ( \Exception $problem ) {
				// A choice that no longer exists. The customer picks this dish again in the menu.
				$key = false;
			}
			$missing += $key ? 0 : 1;
		}
		wc_clear_notices();
		return $missing;
	}
}
