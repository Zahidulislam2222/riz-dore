<?php
/**
 * Deletes personal data after the promised time.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Privacy;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Reports\Sales;
use RizDore\Ordering\Slots\Holds;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Cleaning needs live values.

/** The daily deletion job, also run after every restore. */
final class Privacy {

	private const BATCH = 100;

	/** Any deletion of an order also cleans our own tables. */
	public static function register(): void {
		add_action( 'woocommerce_before_delete_order', array( self::class, 'forget_order' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ), 100 );
	}

	/** Days that personal data is kept. */
	public static function days(): int {
		return Environment::int( 'PERSONAL_DATA_DAYS', 1 );
	}

	/** Delete everything older than the promised time. Returns the number of orders. */
	public static function clean(): int {
		$limit   = Clock::now()->getTimestamp() - DAY_IN_SECONDS * self::days();
		$deleted = 0;
		do {
			$orders = wc_get_orders(
				array(
					'limit'        => self::BATCH,
					'type'         => array( 'shop_order' ),
					'status'       => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash', 'checkout-draft' ) ),
					'date_created' => '<' . $limit,
				)
			);
			$orders = is_array( $orders ) ? $orders : array();
			$full   = count( $orders ) === self::BATCH;
			$before = $deleted;
			foreach ( $orders as $order ) {
				// Money that still has to go back needs its order. The panel shows it until then.
				$deleted += ! ( $order instanceof \WC_Order && Cancel::refund_failed( $order ) ) && $order->delete( true ) ? 1 : 0;
			}
		} while ( $full && $deleted > $before );
		self::clean_leftovers( $limit );
		return $deleted;
	}

	/** Remove the order from our tables. */
	public static function forget_order( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order && $order->get_coupon_codes() ) {
			$others = self::orders_of( $order->get_billing_email() );
			if ( count( $others ) < 2 ) {
				self::forget_codes( $order->get_billing_email() );
			}
		}
		Holds::forget( $order_id );
		Kitchen::forget( $order_id );
		Mailer::forget( $order_id );
	}

	/** Why an order cannot be deleted now: it is being prepared, or money still has to go back. Empty when it can. */
	private static function reason_to_wait( \WC_Order $order ): string {
		if ( in_array( Kitchen::state( $order->get_id() ), Kitchen::OPEN, true ) ) {
			return 'panel.customer_open';
		}
		return Cancel::refund_failed( $order ) ? 'panel.customer_owed' : '';
	}

	/** The same question for everything of a person. */
	public static function person_must_wait( string $email ): string {
		foreach ( self::orders_of( $email ) as $order ) {
			$reason = self::reason_to_wait( $order );
			if ( '' !== $reason ) {
				return $reason;
			}
		}
		return '';
	}

	/** Delete all orders of a person, also those sent from their account with another address. Returns their number. */
	public static function forget_person( string $email ): int {
		$count = 0;
		foreach ( self::orders_of( $email ) as $order ) {
			if ( '' !== self::reason_to_wait( $order ) ) {
				continue;
			}
			// The sums of that day stay as they are, without the order.
			$count += Sales::without( $order, static fn(): bool => (bool) $order->delete( true ) ) ? 1 : 0;
		}
		self::forget_codes( $email );
		return $count;
	}

	/**
	 * Every order with this address or from the account with this address, deleted ones too.
	 *
	 * @return array<int, \WC_Order>
	 */
	public static function orders_of( string $email ): array {
		$list    = array();
		$user    = get_user_by( 'email', $email );
		$user_id = $user ? $user->ID : 0;
		foreach ( array_filter( array( 'billing_email' => $email, 'customer_id' => $user_id ) ) as $field => $value ) {
			$orders = wc_get_orders(
				array(
					'limit'  => -1,
					'type'   => array( 'shop_order' ),
					'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash', 'checkout-draft' ) ),
					$field   => $value,
				)
			);
			foreach ( is_array( $orders ) ? $orders : array() as $order ) {
				if ( $order instanceof \WC_Order ) {
					$list[ $order->get_id() ] = $order;
				}
			}
		}
		return $list;
	}

	/** WooCommerce writes the address of a guest next to each promo code they used. */
	private static function forget_codes( string $email ): void {
		global $wpdb;
		if ( '' !== $email ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE meta_key IN ('_used_by', '_used_by_email') AND meta_value = %s", $wpdb->postmeta, strtolower( $email ) ) );
		}
	}

	/** Customer copies that WooCommerce keeps outside the orders. */
	private static function clean_leftovers( int $limit ): void {
		global $wpdb;
		$wpdb->query( "DELETE c FROM {$wpdb->prefix}wc_customer_lookup c LEFT JOIN {$wpdb->prefix}wc_order_stats s ON s.customer_id = c.customer_id WHERE s.order_id IS NULL AND c.user_id IS NULL" );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE session_expiry < %d', $wpdb->prefix . 'woocommerce_sessions', time() ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('complete','failed','canceled') AND scheduled_date_gmt < %s", $wpdb->prefix . 'actionscheduler_actions', gmdate( 'Y-m-d H:i:s', $limit ) ) );
	}

	/**
	 * A request from a person removes their orders fully.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function erasers( array $erasers ): array {
		$erasers['riz-dore'] = array(
			'eraser_friendly_name' => 'Riz Doré',
			'callback'             => static function ( string $email ): array {
				$removed = self::forget_person( $email ) > 0;
				$reason  = self::person_must_wait( $email );
				return array(
					'items_removed'  => $removed,
					'items_retained' => '' !== $reason,
					'messages'       => '' === $reason ? array() : array( Text::get( $reason ) ),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
}
