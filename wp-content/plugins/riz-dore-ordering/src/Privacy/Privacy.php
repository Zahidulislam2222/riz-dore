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
use RizDore\Ordering\Mail\Mailer;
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
				$deleted += $order->delete( true ) ? 1 : 0;
			}
		} while ( $full && $deleted > $before );
		self::clean_leftovers( $limit );
		return $deleted;
	}

	/** Remove the order from our tables. */
	public static function forget_order( int $order_id ): void {
		Holds::forget( $order_id );
		Kitchen::forget( $order_id );
		Mailer::forget( $order_id );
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
				$count  = 0;
				$orders = wc_get_orders(
					array(
						'limit'         => -1,
						'type'          => array( 'shop_order' ),
						'billing_email' => $email,
					)
				);
				foreach ( is_array( $orders ) ? $orders : array() as $order ) {
					$count += $order->delete( true ) ? 1 : 0;
				}
				return array(
					'items_removed'  => $count > 0,
					'items_retained' => false,
					'messages'       => array(),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
}
