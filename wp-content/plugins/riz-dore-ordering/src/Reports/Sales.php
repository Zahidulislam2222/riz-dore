<?php
/**
 * Sales per day. The sums stay after the orders with their personal data are deleted.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Reports;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Privacy\Privacy;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, always live values.

/** The only writer of the sales table. */
final class Sales {

	private const TRIES = 5;

	/** Table name. */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rd_sales';
	}

	/** Connect to late changes. */
	public static function register(): void {
		foreach ( array( 'woocommerce_order_refunded', 'woocommerce_order_status_cancelled', 'woocommerce_order_status_refunded' ) as $change ) {
			add_action( $change, array( self::class, 'count_order_day' ), 50 );
		}
	}

	/** Count days again. All of them once a day, before old orders are deleted; today and yesterday when somebody looks. */
	public static function recount( int $days = 2 ): void {
		$today = self::today();
		for ( $back = 0; $back < $days; $back++ ) {
			self::count_day( $today->modify( "-{$back} days" ) );
		}
	}

	/** The daily count: a refund or a cancellation can come weeks after the order. */
	public static function recount_all(): void {
		self::recount( max( 1, Privacy::days() - 1 ) );
	}

	/** Is every order of this day still there? An older day keeps its sums. */
	private static function is_complete( \DateTimeImmutable $day ): bool {
		return $day > self::today()->modify( '-' . max( 1, Privacy::days() - 1 ) . ' days' );
	}

	/** Local day of an order. */
	private static function day_of( \WC_Order $order ): \DateTimeImmutable {
		$date = $order->get_date_created();
		return ( new \DateTimeImmutable( '@' . ( $date ? $date->getTimestamp() : Clock::now()->getTimestamp() ) ) )->setTimezone( Clock::zone() )->setTime( 0, 0 );
	}

	/** A cancelled or refunded order changes the sums of its own day. */
	public static function count_order_day( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order && self::is_complete( self::day_of( $order ) ) ) {
			try {
				self::count_day( self::day_of( $order ) );
			} catch ( \RuntimeException $error ) {
				// Never disturb a refund because of a report. The daily job counts again.
				wc_get_logger()->error( $error->getMessage(), array( 'source' => 'riz-dore' ) );
			}
		}
	}

	/**
	 * Delete an order without changing the sums of its day.
	 *
	 * @param callable():bool $delete Deletes the order.
	 */
	public static function without( \WC_Order $order, callable $delete ): bool {
		$day = self::day_of( $order );
		if ( ! self::is_complete( $day ) ) {
			return $delete();
		}
		$rows = self::rows( array( $order ) );
		if ( ! $delete() ) {
			return false;
		}
		self::write( $day, $rows, true );
		self::count_day( $day );
		return true;
	}

	/** Midnight of today in the restaurant. */
	public static function today(): \DateTimeImmutable {
		return Clock::now()->setTimezone( Clock::zone() )->setTime( 0, 0 );
	}

	/** Count one day from its orders. */
	private static function count_day( \DateTimeImmutable $day ): void {
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'type'         => 'shop_order',
				'status'       => array_merge( array( 'processing', 'completed', 'refunded' ), Kitchen::between() ),
				'date_created' => $day->getTimestamp() . '...' . ( $day->modify( '+1 day' )->getTimestamp() - 1 ),
			)
		);
		self::write( $day, self::rows( is_array( $orders ) ? $orders : array() ), false );
	}

	/**
	 * Sums of some orders.
	 *
	 * @param array<mixed> $orders Orders.
	 * @return array<string, array{string, string, string, int, int}>
	 */
	private static function rows( array $orders ): array {
		$rows  = array();
		$add   = static function ( string $kind, string $name, int $quantity, int $cents, string $label = '' ) use ( &$rows ): void {
			$key          = $kind . '|' . $name;
			$rows[ $key ] = array( $kind, $name, $label, ( $rows[ $key ][3] ?? 0 ) + $quantity, ( $rows[ $key ][4] ?? 0 ) + $cents );
		};
		$taxes = array_values( Config::list( 'taxes' ) );
		foreach ( $orders as $order ) {
			// Counted: paid or accepted orders. A refunded one counts only when it was handed over.
			if ( ! $order instanceof \WC_Order || ! $order->has_status( array_merge( array( 'processing', 'completed', 'refunded' ), Kitchen::between() ) ) || ( $order->has_status( 'refunded' ) && 'completed' !== Kitchen::state( $order->get_id() ) ) ) {
				continue;
			}
			$cents = Dish::to_cents( $order->get_total() );
			$add( 'total', 'orders', 1, $cents );
			$add( 'mode', 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup', 1, $cents );
			$add( 'payment', Cancel::paid_online( $order ) ? 'online' : 'cash', 1, $cents );
			if ( Cancel::refunded_cents( $order ) > 0 ) {
				$add( 'total', 'refunds', 1, Cancel::refunded_cents( $order ) );
			}
			if ( (float) $order->get_discount_total() > 0 ) {
				$add( 'total', 'discounts', 1, Dish::to_cents( $order->get_discount_total() ) );
			}
			foreach ( array_values( $order->get_tax_totals() ) as $number => $tax ) {
				$add( 'tax', (string) $number, 1, Dish::to_cents( $tax->amount ), (string) wp_json_encode( $taxes[ $number ] ?? array( 'fr' => $tax->label ), JSON_UNESCAPED_UNICODE ) );
			}
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof \WC_Order_Item_Product ) {
					$names = $item->get_meta( '_rd_names' );
					$names = is_array( $names ) ? $names : array( 'fr' => $item->get_name( 'edit' ) );
					$add( 'dish', (string) $item->get_product_id(), $item->get_quantity(), Dish::to_cents( $order->get_line_total( $item ) ), mb_substr( (string) wp_json_encode( $names, JSON_UNESCAPED_UNICODE ), 0, 400 ) );
				}
			}
		}
		return $rows;
	}

	/**
	 * Save sums of a day: replace the counted ones, or add those of an erased order.
	 *
	 * @param array<string, array{string, string, string, int, int}> $rows Sums.
	 */
	private static function write( \DateTimeImmutable $day, array $rows, bool $erased ): void {
		for ( $try = 1; $try <= self::TRIES; $try++ ) {
			// Two people can open the panel in the same second. The database then stops one of them, and we start over.
			if ( self::write_once( $day->format( 'Y-m-d' ), $rows, $erased ) ) {
				return;
			}
		}
		throw new \RuntimeException( 'The sums of a day could not be saved.' );
	}

	/**
	 * All rows or none.
	 *
	 * @param array<string, array{string, string, string, int, int}> $rows Sums.
	 */
	private static function write_once( string $date, array $rows, bool $erased ): bool {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$good = $erased || false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s AND erased = 0', self::table(), $date ) );
		foreach ( $rows as $row ) {
			list( $kind, $name, $label, $quantity, $cents ) = $row;

			$good = $good && false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, kind, name, label, quantity, cents, erased) VALUES (%s, %s, %s, %s, %d, %d, %d) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), cents = cents + VALUES(cents)', self::table(), $date, $kind, $name, $label, $quantity, $cents, $erased ? 1 : 0 ) );
		}
		if ( ! $good ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		return false !== $wpdb->query( 'COMMIT' );
	}

	/**
	 * Sums of a period.
	 *
	 * @return array<string, array<string, array{label: array<string, string>, quantity: int, cents: int}>>
	 */
	public static function sums( string $from, string $to ): array {
		global $wpdb;
		$list = array_fill_keys( array( 'total', 'mode', 'payment', 'dish', 'tax' ), array() );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, name, MAX(label) AS label, SUM(quantity) AS quantity, SUM(cents) AS cents FROM %i WHERE day BETWEEN %s AND %s GROUP BY kind, name ORDER BY SUM(quantity) DESC, name', self::table(), $from, $to ) );
		foreach ( (array) $rows as $row ) {
			$label                            = json_decode( (string) $row->label, true );
			$list[ $row->kind ][ $row->name ] = array(
				'label'    => is_array( $label ) ? $label : array(),
				'quantity' => (int) $row->quantity,
				'cents'    => (int) $row->cents,
			);
		}
		return $list;
	}

	/**
	 * Orders and sales of each day, days without orders included.
	 *
	 * @return array<string, array{orders: int, cents: int, refunds: int}>
	 */
	public static function days( string $from, string $to ): array {
		global $wpdb;
		$list = array();
		$end  = new \DateTimeImmutable( $to );
		for ( $day = new \DateTimeImmutable( $from ); $day <= $end; $day = $day->modify( '+1 day' ) ) {
			$list[ $day->format( 'Y-m-d' ) ] = array(
				'orders'  => 0,
				'cents'   => 0,
				'refunds' => 0,
			);
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT day, name, SUM(quantity) AS quantity, SUM(cents) AS cents FROM %i WHERE kind = 'total' AND name IN ('orders','refunds') AND day BETWEEN %s AND %s GROUP BY day, name", self::table(), $from, $to ) ) as $row ) {
			if ( 'orders' === $row->name ) {
				$list[ $row->day ]['orders'] = (int) $row->quantity;
				$list[ $row->day ]['cents']  = (int) $row->cents;
			} else {
				$list[ $row->day ]['refunds'] = (int) $row->cents;
			}
		}
		return $list;
	}
}
