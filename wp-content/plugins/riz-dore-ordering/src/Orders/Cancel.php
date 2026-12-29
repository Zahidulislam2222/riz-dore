<?php
/**
 * Cancelling an order and giving money back.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Orders;

use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Payment\StripeRefunds;

/** The only place that gives money back. */
final class Cancel {

	public const REASONS = array( 'sold_out', 'busy', 'closing', 'address', 'customer', 'other' );

	private const REASON = '_rd_cancel_reason';
	private const OWED   = '_rd_refund_owed';

	/** Connect to refunds made anywhere, also in the payment service's own pages. */
	public static function register(): void {
		add_action( 'woocommerce_order_refunded', array( self::class, 'settle' ) );
	}

	/**
	 * Cancel an order that is still in one of these stages, and pay the customer back.
	 * False when somebody was faster. A payment service that does not answer never blocks the kitchen:
	 * the order is cancelled and the panel shows that the money still has to go back.
	 *
	 * @param list<string> $from Stages.
	 */
	public static function run( int $order_id, array $from, string $reason ): bool {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Kitchen::stop( $order_id, $from, get_current_user_id() ) ) {
			return false;
		}
		$order->update_meta_data( self::REASON, in_array( $reason, self::REASONS, true ) ? $reason : 'other' );
		self::finish( $order );
		return true;
	}

	/** Free the place, tell the customer, give the money back. The debt is written down before the payment service is asked. */
	private static function finish( \WC_Order $order ): void {
		if ( self::paid_online( $order ) && self::left_cents( $order ) > 0 ) {
			$order->update_meta_data( self::OWED, 'yes' );
		}
		$order->save();
		if ( ! $order->has_status( array( 'refunded', 'cancelled' ) ) ) {
			$order->update_status( 'cancelled' );
		}
		self::pay_back( $order->get_id() );
	}

	/** An order whose cancellation was cut off half-way, for example by a restart, is finished by the next job. */
	public static function finish_broken(): void {
		foreach ( Kitchen::stopped_but_open() as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				self::finish( $order );
			}
		}
	}

	/** Pay back all that is left of a cancelled online payment. Also used to try again after a failure. */
	public static function pay_back( int $order_id ): bool {
		$order = wc_get_order( $order_id );
		return ! $order instanceof \WC_Order || ! self::paid_online( $order ) || self::refund( $order_id, null );
	}

	/**
	 * Give an amount back, or all that is left. Two clicks at once wait for each other, so it can never be more than was paid.
	 *
	 * @param int|null $cents Amount, null for the rest.
	 */
	public static function refund( int $order_id, ?int $cents ): bool {
		return self::alone( $order_id, static fn( \WC_Order $order ): bool => null !== $order->get_date_paid() && self::refund_alone( $order, $cents ) );
	}

	/**
	 * Do something with the money of an order while nobody else can. The order is read again after waiting.
	 *
	 * @param callable(\WC_Order):bool $work Work.
	 */
	private static function alone( int $order_id, callable $work ): bool {
		global $wpdb;
		$lock = "rd_refund_{$wpdb->prefix}{$order_id}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 20)', $lock ) ) ) {
			return false;
		}
		try {
			// While we waited, another request may have refunded. WooCommerce would still show us the old sum.
			\WC_Cache_Helper::invalidate_cache_group( 'orders' );
			$order = wc_get_order( $order_id );
			return $order instanceof \WC_Order && $work( $order );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/** The refund itself. Runs inside the lock. */
	private static function refund_alone( \WC_Order $order, ?int $cents ): bool {
		$found = self::match_service( $order );
		if ( null === $found ) {
			return false;
		}
		if ( $found > 0 ) {
			// An earlier try had worked and is written down now. Never send that money twice.
			self::tell( $order->get_id() );
			if ( null !== $cents ) {
				return $found === $cents;
			}
			$order = wc_get_order( $order->get_id() );
			if ( ! $order instanceof \WC_Order ) {
				return false;
			}
		}
		$left = self::left_cents( $order );
		if ( null === $cents && 0 === $left ) {
			self::settle( $order->get_id() );
			return true;
		}
		$cents = $cents ?? $left;
		return $cents >= 1 && $cents <= $left && self::send_back( $order, $cents );
	}

	/** Email about the refund. After a cancellation, the cancellation email already says it. */
	private static function tell( int $order_id ): void {
		if ( 'cancelled' !== Kitchen::state( $order_id ) ) {
			Mailer::again( $order_id, 'refund' );
		}
	}

	/** Write down refunds that Stripe made but whose answer got lost. Gives their sum, null when Stripe does not answer. */
	private static function match_service( \WC_Order $order ): ?int {
		$there = StripeRefunds::of( $order );
		if ( null === $there ) {
			return 0;
		}
		if ( $there['cents'] < 0 ) {
			return null;
		}
		$missing = min( self::left_cents( $order ), $there['cents'] - self::refunded_cents( $order ) );
		if ( $missing < 1 ) {
			return 0;
		}
		StripeRefunds::remember( $order, $there['id'] );
		self::write_down( $order->get_id(), $missing );
		return $missing;
	}

	/** Record money that went back outside this site. No payment service is asked. */
	private static function write_down( int $order_id, int $cents ): void {
		wc_create_refund(
			array(
				'order_id'       => $order_id,
				'amount'         => (string) ( $cents / 100 ),
				'refund_payment' => false,
				'restock_items'  => false,
			)
		);
		self::settle( $order_id );
	}

	/** A manager already paid the rest back in another way, for example in the pages of PayPal. */
	public static function paid_elsewhere( int $order_id ): void {
		self::alone(
			$order_id,
			static function ( \WC_Order $order ): bool {
				if ( self::refund_failed( $order ) && self::left_cents( $order ) > 0 ) {
					self::write_down( $order->get_id(), self::left_cents( $order ) );
				}
				return true;
			}
		);
	}

	/** Ask the payment service. Runs inside the lock. */
	private static function send_back( \WC_Order $order, int $cents ): bool {
		try {
			$result  = wc_create_refund(
				array(
					'order_id'       => $order->get_id(),
					'amount'         => (string) ( $cents / 100 ),
					'refund_payment' => self::paid_online( $order ),
					'restock_items'  => false,
				)
			);
			$problem = is_wp_error( $result ) ? $result->get_error_message() : '';
		} catch ( \Throwable $error ) {
			$problem = $error->getMessage();
		}
		if ( '' !== $problem ) {
			wc_get_logger()->error( "Refund of order {$order->get_id()}: {$problem}", array( 'source' => 'riz-dore' ) );
			return false;
		}
		self::tell( $order->get_id() );
		return true;
	}

	/** After every refund: no debt left means no warning left. */
	public static function settle( int $order_id ): void {
		\WC_Cache_Helper::invalidate_cache_group( 'orders' );
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order && self::refund_failed( $order ) && 0 === self::left_cents( $order ) ) {
			$order->delete_meta_data( self::OWED );
			$order->save();
		}
	}

	/** Was it paid with a card or PayPal? */
	public static function paid_online( \WC_Order $order ): bool {
		return 'cod' !== $order->get_payment_method() && null !== $order->get_date_paid();
	}

	/** What can still be paid back, in cents. */
	public static function left_cents( \WC_Order $order ): int {
		return max( 0, Dish::to_cents( $order->get_total() ) - self::refunded_cents( $order ) );
	}

	/** What was paid back, in cents. */
	public static function refunded_cents( \WC_Order $order ): int {
		return Dish::to_cents( $order->get_total_refunded() );
	}

	/** Does the customer still wait for money? */
	public static function refund_failed( \WC_Order $order ): bool {
		return 'yes' === $order->get_meta( self::OWED );
	}

	/**
	 * Cancelled orders whose money did not go back.
	 *
	 * @return list<\WC_Order>
	 */
	public static function unpaid_refunds(): array {
		$orders = wc_get_orders(
			array(
				'limit'      => 20,
				'type'       => 'shop_order',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Orders are deleted after 30 days, so there are few.
					array(
						'key'   => self::OWED,
						'value' => 'yes',
					),
				),
			)
		);
		return array_values( array_filter( is_array( $orders ) ? $orders : array(), static fn( mixed $order ): bool => $order instanceof \WC_Order ) );
	}

	/** Reason in words for the customer, empty when there is none. */
	public static function reason_text( \WC_Order $order ): string {
		$reason = (string) $order->get_meta( self::REASON );
		return in_array( $reason, self::REASONS, true ) ? Text::get( 'reason.' . $reason ) : '';
	}
}
