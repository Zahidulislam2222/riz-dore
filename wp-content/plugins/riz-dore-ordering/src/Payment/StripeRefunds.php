<?php
/**
 * What Stripe itself says about the refunds of a payment.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Payment;

/** An answer can get lost after Stripe has already paid the money back. So we ask before we send money again. */
final class StripeRefunds {

	/**
	 * Sum that Stripe has paid back, and its newest refund.
	 *
	 * @return array{cents: int, id: string}|null Null for other payments. Cents -1: Stripe does not answer.
	 */
	public static function of( \WC_Order $order ): ?array {
		$charge = $order->get_transaction_id();
		if ( ! class_exists( \WC_Stripe_API::class ) || ! str_starts_with( $order->get_payment_method(), 'stripe' ) || ! preg_match( '/^(ch|py)_\w+$/', $charge ) ) {
			return null;
		}
		$answer = \WC_Stripe_API::retrieve( 'charges/' . $charge . '?expand[]=refunds' );
		if ( ! is_object( $answer ) || is_wp_error( $answer ) || ! isset( $answer->amount_refunded ) ) {
			return array(
				'cents' => -1,
				'id'    => '',
			);
		}
		return array(
			'cents' => (int) $answer->amount_refunded,
			'id'    => (string) ( $answer->refunds->data[0]->id ?? '' ),
		);
	}

	/** Remember the newest refund, so that a late message about it is not counted a second time. */
	public static function remember( \WC_Order $order, string $id ): void {
		if ( '' !== $id && class_exists( \WC_Stripe_Order_Helper::class ) ) {
			\WC_Stripe_Order_Helper::get_instance()->update_stripe_refund_id( $order, $id );
			$order->save();
		}
	}
}
